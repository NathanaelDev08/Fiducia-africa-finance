<?php

namespace App\Modules\Accounting\Services;

use App\Models\Company;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\FiscalYear;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalItem;
use App\Modules\Reporting\Services\AccountingReportService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SyscohadaComplianceService
{
    public function __construct(
        private readonly AccountingReportService $reporting,
    ) {}

    /**
     * Balance âgée des comptes clients (411*) et fournisseurs (401*).
     */
    public function agedBalance(Company $company, string $asOfDate): array
    {
        $asOf = Carbon::parse($asOfDate)->startOfDay();
        $clients = $this->emptyBuckets();
        $suppliers = $this->emptyBuckets();

        $salesInvoices = DB::table('sales_invoices')
            ->join('clients', 'sales_invoices.client_id', '=', 'clients.id')
            ->where('sales_invoices.company_id', $company->id)
            ->whereNotIn('sales_invoices.status', ['cancelled', 'paid'])
            ->select(
                'sales_invoices.id',
                'sales_invoices.reference',
                'clients.name as party_name',
                'sales_invoices.invoice_date',
                'sales_invoices.due_date',
                'sales_invoices.total_ttc',
                'sales_invoices.amount_paid',
            )
            ->get();

        foreach ($salesInvoices as $inv) {
            $remaining = round((float) $inv->total_ttc - (float) $inv->amount_paid, 2);
            if ($remaining <= 0.005) {
                continue;
            }
            $refDate = $inv->due_date ?: $inv->invoice_date;
            $days = max(0, (int) Carbon::parse($refDate)->startOfDay()->diffInDays($asOf, false));
            $this->pushBucket($clients, $days, [
                'id' => $inv->id,
                'reference' => $inv->reference,
                'party' => $inv->party_name,
                'due_date' => $refDate,
                'days_overdue' => $days,
                'remaining' => $remaining,
            ]);
        }

        $purchaseInvoices = DB::table('purchase_invoices')
            ->join('suppliers', 'purchase_invoices.supplier_id', '=', 'suppliers.id')
            ->where('purchase_invoices.company_id', $company->id)
            ->whereNotIn('purchase_invoices.status', ['cancelled', 'paid'])
            ->select(
                'purchase_invoices.id',
                'purchase_invoices.reference',
                'suppliers.name as party_name',
                'purchase_invoices.invoice_date',
                'purchase_invoices.due_date',
                'purchase_invoices.total_ttc',
                'purchase_invoices.amount_paid',
            )
            ->get();

        foreach ($purchaseInvoices as $inv) {
            $remaining = round((float) $inv->total_ttc - (float) $inv->amount_paid, 2);
            if ($remaining <= 0.005) {
                continue;
            }
            $refDate = $inv->due_date ?: $inv->invoice_date;
            $days = max(0, (int) Carbon::parse($refDate)->startOfDay()->diffInDays($asOf, false));
            $this->pushBucket($suppliers, $days, [
                'id' => $inv->id,
                'reference' => $inv->reference,
                'party' => $inv->party_name,
                'due_date' => $refDate,
                'days_overdue' => $days,
                'remaining' => $remaining,
            ]);
        }

        return [
            'as_of' => $asOf->toDateString(),
            'clients' => $clients,
            'suppliers' => $suppliers,
        ];
    }

    /**
     * Lignes de tiers (401/411) disponibles pour le lettrage.
     */
    public function thirdPartyItems(Company $company, string $prefix = '411'): array
    {
        return DB::table('journal_items')
            ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
            ->join('accounts', 'journal_items.account_id', '=', 'accounts.id')
            ->join('journals', 'journal_entries.journal_id', '=', 'journals.id')
            ->where('journal_entries.company_id', $company->id)
            ->where('journal_entries.status', 'posted')
            ->where('accounts.number', 'like', $prefix . '%')
            ->orderBy('journal_entries.entry_date')
            ->orderBy('journal_items.id')
            ->limit(250)
            ->get([
                'journal_items.id',
                'journal_entries.entry_date',
                'journal_entries.reference',
                'journals.code as journal_code',
                'accounts.number as account_number',
                'accounts.name as account_name',
                'journal_items.description',
                'journal_items.debit',
                'journal_items.credit',
                'journal_items.lettering_code',
            ])
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'entry_date' => substr((string) $row->entry_date, 0, 10),
                'reference' => $row->reference,
                'journal_code' => $row->journal_code,
                'account_number' => $row->account_number,
                'account_name' => $row->account_name,
                'description' => $row->description,
                'debit' => round((float) $row->debit, 2),
                'credit' => round((float) $row->credit, 2),
                'lettering_code' => $row->lettering_code,
            ])
            ->all();
    }

    /**
     * Lettrer un ensemble de lignes de journal tiers.
     */
    public function letterItems(Company $company, array $itemIds, ?string $customCode = null): array
    {
        return DB::transaction(function () use ($company, $itemIds, $customCode): array {
            $items = DB::table('journal_items')
                ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
                ->where('journal_entries.company_id', $company->id)
                ->whereIn('journal_items.id', $itemIds)
                ->lockForUpdate()
                ->get(['journal_items.id', 'journal_items.debit', 'journal_items.credit', 'journal_items.account_id']);

            if ($items->count() < 2) {
                throw new \InvalidArgumentException('Sélectionnez au moins deux lignes appartenant à cette entreprise.');
            }

            $totalDebit = round((float) $items->sum('debit'), 2);
            $totalCredit = round((float) $items->sum('credit'), 2);
            $diff = round($totalDebit - $totalCredit, 2);

            $code = $customCode && trim($customCode) !== ''
                ? Str::upper(Str::limit(trim($customCode), 16, ''))
                : 'L' . now()->format('ymd') . strtoupper(Str::random(3));

            DB::table('journal_items')
                ->whereIn('id', $items->pluck('id'))
                ->update(['lettering_code' => $code, 'updated_at' => now()]);

            return [
                'code' => $code,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'difference' => $diff,
                'balanced' => abs($diff) <= 0.01,
                'count' => $items->count(),
            ];
        });
    }

    /**
     * Assistant de clôture d'exercice : génère l'affectation du résultat et les à-nouveaux N+1.
     */
    public function closeFiscalYear(Company $company, FiscalYear $fiscalYear, bool $generateOpening = true): array
    {
        abort_unless((int) $fiscalYear->company_id === (int) $company->id, 404);
        if ($fiscalYear->status === 'closed') {
            throw new \InvalidArgumentException('Cet exercice est déjà clôturé.');
        }

        return DB::transaction(function () use ($company, $fiscalYear, $generateOpening): array {
            $start = $fiscalYear->start_date->toDateString();
            $end = $fiscalYear->end_date->toDateString();

            $balances = DB::table('journal_items')
                ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
                ->join('accounts', 'journal_items.account_id', '=', 'accounts.id')
                ->where('journal_entries.company_id', $company->id)
                ->where('journal_entries.status', 'posted')
                ->whereBetween('journal_entries.entry_date', [$start, $end])
                ->groupBy('accounts.id', 'accounts.number', 'accounts.name', 'accounts.class_number')
                ->select(
                    'accounts.id',
                    'accounts.number',
                    'accounts.name',
                    'accounts.class_number',
                    DB::raw('SUM(journal_items.debit) as total_debit'),
                    DB::raw('SUM(journal_items.credit) as total_credit'),
                )
                ->get();

            $totalDebit = round((float) $balances->sum('total_debit'), 2);
            $totalCredit = round((float) $balances->sum('total_credit'), 2);

            if (abs($totalDebit - $totalCredit) > 0.01) {
                throw new \InvalidArgumentException("Balance déséquilibrée : Débit {$totalDebit} vs Crédit {$totalCredit}.");
            }

            $revenues = (float) $balances->where('class_number', 7)->sum(fn ($r) => $r->total_credit - $r->total_debit);
            $expenses = (float) $balances->where('class_number', 6)->sum(fn ($r) => $r->total_debit - $r->total_credit);
            $netResult = round($revenues - $expenses, 2);

            $anEntry = null;
            if ($generateOpening) {
                $chart = ChartAccount::firstOrCreate(
                    ['company_id' => $company->id],
                    ['name' => 'Plan SYSCOHADA', 'slug' => 'syscohada', 'standard' => 'SYSCOHADA', 'is_active' => true],
                );
                $anJournal = Journal::firstOrCreate(
                    ['company_id' => $company->id, 'code' => 'AN'],
                    ['name' => 'À-nouveaux', 'type' => 'opening', 'is_active' => true],
                );

                $resultAccountNumber = $netResult >= 0 ? '131000' : '139000';
                $resultAccount = Account::firstOrCreate(
                    ['company_id' => $company->id, 'number' => $resultAccountNumber],
                    [
                        'chart_account_id' => $chart->id,
                        'name' => $netResult >= 0 ? 'Résultat net : Bénéfice' : 'Résultat net : Perte',
                        'class_number' => 1,
                        'type' => 'equity',
                        'is_active' => true,
                    ],
                );

                $openingDate = $fiscalYear->end_date->copy()->addDay()->toDateString();
                $anEntry = JournalEntry::create([
                    'company_id' => $company->id,
                    'journal_id' => $anJournal->id,
                    'entry_date' => $openingDate,
                    'reference' => 'AN-' . $fiscalYear->end_date->copy()->addDay()->format('Y'),
                    'description' => "À-nouveaux de clôture — {$fiscalYear->name}",
                    'status' => 'draft',
                    'source_type' => 'fiscal_year_closing',
                    'source_id' => $fiscalYear->id,
                    'total_debit' => 0,
                    'total_credit' => 0,
                ]);

                $sumD = 0.0;
                $sumC = 0.0;
                foreach ($balances->whereIn('class_number', [1, 2, 3, 4, 5]) as $row) {
                    $solde = round((float) $row->total_debit - (float) $row->total_credit, 2);
                    if (abs($solde) < 0.01) {
                        continue;
                    }
                    $debit = $solde > 0 ? $solde : 0;
                    $credit = $solde < 0 ? abs($solde) : 0;
                    JournalItem::create([
                        'journal_entry_id' => $anEntry->id,
                        'account_id' => $row->id,
                        'debit' => $debit,
                        'credit' => $credit,
                        'description' => "AN {$row->number} - {$row->name}",
                    ]);
                    $sumD += $debit;
                    $sumC += $credit;
                }

                if (abs($netResult) >= 0.01) {
                    $debit = $netResult < 0 ? abs($netResult) : 0;
                    $credit = $netResult > 0 ? $netResult : 0;
                    JournalItem::create([
                        'journal_entry_id' => $anEntry->id,
                        'account_id' => $resultAccount->id,
                        'debit' => $debit,
                        'credit' => $credit,
                        'description' => "Affectation résultat {$fiscalYear->name}",
                    ]);
                    $sumD += $debit;
                    $sumC += $credit;
                }

                $sumD = round($sumD, 2);
                $sumC = round($sumC, 2);
                $anEntry->update([
                    'total_debit' => $sumD,
                    'total_credit' => $sumC,
                    'status' => abs($sumD - $sumC) <= 0.01 && $sumD > 0 ? 'posted' : 'draft',
                ]);
            }

            $update = ['status' => 'closed'];
            if (\Illuminate\Support\Facades\Schema::hasColumn('fiscal_years', 'notes')) {
                $update['notes'] = trim(($fiscalYear->notes ? $fiscalYear->notes . "\n" : '') . 'Clôturé le ' . now()->toDateString() . " · Résultat net : {$netResult}");
            }
            $fiscalYear->update($update);

            return [
                'fiscal_year' => $fiscalYear->name,
                'net_result' => $netResult,
                'result_account' => $netResult >= 0 ? '131000' : '139000',
                'opening_entry_id' => $anEntry?->id,
                'opening_entry_reference' => $anEntry?->reference,
            ];
        });
    }

    /**
     * Liasse fiscale / États financiers SYSCOHADA structurés par masses.
     */
    public function syscohadaLiasse(Company $company): array
    {
        $balance = $this->reporting->getTrialBalance($company);
        $pnl = $this->reporting->getProfitAndLoss($company);
        $bs = $this->reporting->getBalanceSheet($company);
        $charts = $this->reporting->getCharts($company);

        $sumDebitMinusCredit = fn (array $prefixes) => round((float) $balance->filter(function ($r) use ($prefixes) {
            foreach ($prefixes as $p) {
                if (str_starts_with((string) $r->number, $p)) {
                    return true;
                }
            }
            return false;
        })->sum(fn ($r) => (float) $r->total_debit - (float) $r->total_credit), 2);

        $sumCreditMinusDebit = fn (array $prefixes) => round((float) $balance->filter(function ($r) use ($prefixes) {
            foreach ($prefixes as $p) {
                if (str_starts_with((string) $r->number, $p)) {
                    return true;
                }
            }
            return false;
        })->sum(fn ($r) => (float) $r->total_credit - (float) $r->total_debit), 2);

        $actifImmobilise = $sumDebitMinusCredit(['2']);
        $actifCirculant = $sumDebitMinusCredit(['3', '41', '42', '43', '44', '45', '46', '47']);
        $tresorerieActif = max(0, $sumDebitMinusCredit(['5']));
        $capitauxPropres = round($sumCreditMinusDebit(['10', '11', '12', '13', '14']) + (float) $pnl['net_income'], 2);
        $dettesFinancieres = $sumCreditMinusDebit(['16', '17', '18', '19']);
        $passifCirculant = $sumCreditMinusDebit(['40', '42', '43', '44', '47', '48']);
        $tresoreriePassif = max(0, $sumCreditMinusDebit(['5']));

        $fluxOperationnel = round((float) $pnl['net_income'] + $sumDebitMinusCredit(['68']), 2);
        $fluxInvestissement = round(-$sumDebitMinusCredit(['21', '22', '23', '24']), 2);
        $fluxFinancement = round($sumCreditMinusDebit(['10', '16']) - $sumDebitMinusCredit(['16']), 2);

        return [
            'bilan' => [
                'actif_immobilise' => $actifImmobilise,
                'actif_circulant' => $actifCirculant,
                'tresorerie_actif' => $tresorerieActif,
                'total_actif' => round($actifImmobilise + $actifCirculant + $tresorerieActif, 2),
                'capitaux_propres' => $capitauxPropres,
                'dettes_financieres' => $dettesFinancieres,
                'passif_circulant' => $passifCirculant,
                'tresorerie_passif' => $tresoreriePassif,
                'total_passif' => round($capitauxPropres + $dettesFinancieres + $passifCirculant + $tresoreriePassif, 2),
                'raw_assets' => $bs['total_assets'],
                'raw_liabilities' => $bs['total_liabilities'],
            ],
            'compte_resultat' => [
                'total_produits' => round((float) $pnl['total_revenues'], 2),
                'total_charges' => round((float) $pnl['total_expenses'], 2),
                'resultat_net' => round((float) $pnl['net_income'], 2),
                'expenses' => $pnl['expenses']->values()->all(),
                'revenues' => $pnl['revenues']->values()->all(),
            ],
            'tafire_flux' => [
                'flux_operationnel' => $fluxOperationnel,
                'flux_investissement' => $fluxInvestissement,
                'flux_financement' => $fluxFinancement,
                'variation_tresorerie' => round($fluxOperationnel + $fluxInvestissement + $fluxFinancement, 2),
                'courbe' => $charts['cashflow'],
            ],
            'notes_annexes' => [
                'referentiel' => 'SYSCOHADA Révisé (zone UEMOA / OHADA)',
                'devise' => $company->currency ?: 'XOF',
                'regime_fiscal' => $company->tax_regime ?: 'Non renseigné',
                'nombre_comptes_mouvementes' => $balance->count(),
                'date_generation' => now()->toDateString(),
            ],
        ];
    }

    /**
     * Synthèse analytique par centre de coût / projet / agence.
     */
    public function analyticSummary(Company $company): array
    {
        $centers = DB::table('cost_centers')
            ->where('company_id', $company->id)
            ->orderBy('code')
            ->get();

        $totals = DB::table('analytic_lines')
            ->join('journal_items', 'analytic_lines.journal_item_id', '=', 'journal_items.id')
            ->join('accounts', 'journal_items.account_id', '=', 'accounts.id')
            ->where('analytic_lines.company_id', $company->id)
            ->groupBy('analytic_lines.cost_center_id', 'accounts.class_number')
            ->select(
                'analytic_lines.cost_center_id',
                'accounts.class_number',
                DB::raw('SUM(analytic_lines.amount) as total_amount'),
            )
            ->get()
            ->groupBy('cost_center_id');

        return $centers->map(function ($center) use ($totals) {
            $rows = $totals->get($center->id, collect());
            $charges = round((float) $rows->where('class_number', 6)->sum('total_amount'), 2);
            $produits = round((float) $rows->where('class_number', 7)->sum('total_amount'), 2);

            return [
                'id' => $center->id,
                'code' => $center->code,
                'name' => $center->name,
                'type' => $center->type,
                'is_active' => (bool) $center->is_active,
                'charges' => $charges,
                'produits' => $produits,
                'marge' => round($produits - $charges, 2),
            ];
        })->all();
    }

    /**
     * Export FEC normalisé (18 colonnes standard).
     */
    public function fecRows(Company $company, ?string $dateFrom = null, ?string $dateTo = null)
    {
        return DB::table('journal_items')
            ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
            ->join('journals', 'journal_entries.journal_id', '=', 'journals.id')
            ->join('accounts', 'journal_items.account_id', '=', 'accounts.id')
            ->where('journal_entries.company_id', $company->id)
            ->where('journal_entries.status', 'posted')
            ->when($dateFrom, fn ($q) => $q->where('journal_entries.entry_date', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->where('journal_entries.entry_date', '<=', $dateTo))
            ->orderBy('journal_entries.entry_date')
            ->orderBy('journal_entries.id')
            ->orderBy('journal_items.id')
            ->get([
                'journals.code as journal_code',
                'journals.name as journal_name',
                'journal_entries.id as entry_id',
                'journal_entries.entry_date',
                'journal_entries.reference',
                'journal_entries.description as entry_description',
                'journal_entries.updated_at as validated_at',
                'accounts.number as account_number',
                'accounts.name as account_name',
                'journal_items.description as item_description',
                'journal_items.debit',
                'journal_items.credit',
                'journal_items.lettering_code',
            ]);
    }

    private function emptyBuckets(): array
    {
        return [
            '0_30' => 0.0,
            '31_60' => 0.0,
            '61_90' => 0.0,
            'over_90' => 0.0,
            'total' => 0.0,
            'items' => [],
        ];
    }

    private function pushBucket(array &$bucket, int $days, array $item): void
    {
        if ($days <= 30) {
            $bucket['0_30'] = round($bucket['0_30'] + $item['remaining'], 2);
            $item['bucket'] = '0-30 j';
        } elseif ($days <= 60) {
            $bucket['31_60'] = round($bucket['31_60'] + $item['remaining'], 2);
            $item['bucket'] = '31-60 j';
        } elseif ($days <= 90) {
            $bucket['61_90'] = round($bucket['61_90'] + $item['remaining'], 2);
            $item['bucket'] = '61-90 j';
        } else {
            $bucket['over_90'] = round($bucket['over_90'] + $item['remaining'], 2);
            $item['bucket'] = '+90 j';
        }

        $bucket['total'] = round($bucket['total'] + $item['remaining'], 2);
        $bucket['items'][] = $item;
    }
}
