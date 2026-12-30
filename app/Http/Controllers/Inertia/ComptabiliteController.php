<?php
namespace App\Http\Controllers\Inertia;

use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\StoreAccountingEntryRequest;
use App\Modules\Accounting\Models\AccountingEntry;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\AssetCategory;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\FiscalYear;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalItem;
use App\Modules\Accounting\Models\PaymentMethod;
use App\Modules\Accounting\Models\Period;
use App\Modules\Accounting\Models\Tax;
use App\Modules\Accounting\Services\SyscohadaComplianceService;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Sales\Models\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ComptabiliteController extends Controller
{
    public function ecritures(Request $request)
    {
        $this->authorize('viewAny', AccountingEntry::class);
        $company = app()->bound('current_company') ? app('current_company') : null;

        $entriesQuery = $company ? JournalEntry::where('company_id', $company->id)
            ->with(['journal', 'items']) : null;
        $filters = $request->validate([
            'entry_id' => ['nullable', 'integer', 'min:1'],
            'journal_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $focusedEntryId = $filters['entry_id'] ?? null;
        $activeJournalId = $filters['journal_id'] ?? null;

        if ($entriesQuery && $focusedEntryId !== null) {
            $entriesQuery->whereKey($focusedEntryId);
        }

        if ($entriesQuery && $activeJournalId !== null) {
            $entriesQuery->where('journal_id', $activeJournalId);
        }

        $search = trim((string) $request->query('search', ''));
        if ($entriesQuery && $search !== '') {
            $normalizedSearch = strtolower($search);
            $entriesQuery->where(function ($query) use ($normalizedSearch) {
                $query->whereRaw('LOWER(reference) LIKE ?', ["%{$normalizedSearch}%"])
                    ->orWhereRaw('LOWER(description) LIKE ?', ["%{$normalizedSearch}%"])
                    ->orWhereHas('journal', fn ($journalQuery) => $journalQuery
                        ->whereRaw('LOWER(code) LIKE ?', ["%{$normalizedSearch}%"])
                        ->orWhereRaw('LOWER(name) LIKE ?', ["%{$normalizedSearch}%"]));
            });
        }

        $entries = $entriesQuery
            ? $entriesQuery->latest('entry_date')->latest('id')
                ->paginate(25)
                ->withQueryString()
            : null;

        $entryData = $entries ? $entries->through(fn ($e) => [
                'id' => $e->id,
                'entry_date' => $e->entry_date->toDateString(),
                'reference' => $e->reference,
                'description' => $e->description,
                'journal' => $e->journal?->code,
                'journal_id' => $e->journal_id,
                'journal_name' => $e->journal?->name,
                'journal_type' => $e->journal?->type,
                'items_count' => $e->items->count(),
                'status' => $e->status,
                'total_debit' => (float) $e->items->sum('debit'),
                'total_credit' => (float) $e->items->sum('credit'),
            ]) : [
                'data' => [],
                'current_page' => 1,
                'last_page' => 1,
                'per_page' => 25,
                'total' => 0,
                'from' => null,
                'to' => null,
            ];

        $chart = $company ? ChartAccount::where('company_id', $company->id)->first() : null;

        $accounts = $chart ? Account::where('chart_account_id', $chart->id)
            ->orderBy('number')->get()
            ->map(fn ($a) => [
                'id' => $a->id, 'number' => $a->number, 'name' => $a->name,
                'class_number' => $a->class_number, 'type' => $a->type,
                'is_active' => (bool) $a->is_active,
            ]) : collect();

        $journalStats = $company
            ? JournalEntry::where('company_id', $company->id)
                ->select(
                    'journal_id',
                    DB::raw('COUNT(*) as entries_count'),
                    DB::raw("SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft_count"),
                    DB::raw('COALESCE(SUM(total_debit), 0) as total_amount'),
                )
                ->groupBy('journal_id')
                ->get()
                ->keyBy('journal_id')
            : collect();

        $journals = $company ? Journal::where('company_id', $company->id)
            ->with('defaultAccount:id,number,name')
            ->orderBy('code')->get()
            ->map(function ($j) use ($journalStats) {
                $stat = $journalStats->get($j->id);
                return [
                    'id' => $j->id,
                    'code' => $j->code,
                    'name' => $j->name,
                    'type' => $j->type,
                    'default_account_id' => $j->default_account_id,
                    'default_account_label' => $j->defaultAccount ? "{$j->defaultAccount->number} — {$j->defaultAccount->name}" : null,
                    'next_number_pattern' => $j->next_number_pattern,
                    'entries_count' => (int) ($stat->entries_count ?? 0),
                    'draft_count' => (int) ($stat->draft_count ?? 0),
                    'total_amount' => round((float) ($stat->total_amount ?? 0), 2),
                    'is_active' => (bool) $j->is_active,
                ];
            }) : collect();

        $fiscalYears = $company ? FiscalYear::where('company_id', $company->id)
            ->orderByDesc('start_date')->get()
            ->map(fn ($fy) => [
                'id' => $fy->id, 'name' => $fy->name,
                'start_date' => $fy->start_date->toDateString(),
                'end_date' => $fy->end_date->toDateString(),
                'status' => $fy->status,
            ]) : collect();

        $periods = $company ? Period::where('company_id', $company->id)
            ->orderByDesc('start_date')->get()
            ->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name,
                'start_date' => $p->start_date->toDateString(),
                'end_date' => $p->end_date->toDateString(),
                'status' => $p->status,
            ]) : collect();

        $taxes = $company && Schema::hasTable('taxes')
            ? Tax::where('company_id', $company->id)
                ->with(['rates', 'salesAccount:id,number,name', 'purchaseAccount:id,number,name'])
                ->orderBy('code')
                ->get()
                ->map(fn (Tax $t) => [
                    'id' => $t->id,
                    'code' => $t->code,
                    'name' => $t->name,
                    'type' => $t->type,
                    'scope' => $t->scope,
                    'rate' => (float) ($t->rates->sortByDesc('effective_from')->first()?->rate ?? 0),
                    'sales_account_id' => $t->sales_account_id,
                    'sales_account_label' => $t->salesAccount ? "{$t->salesAccount->number} — {$t->salesAccount->name}" : null,
                    'purchase_account_id' => $t->purchase_account_id,
                    'purchase_account_label' => $t->purchaseAccount ? "{$t->purchaseAccount->number} — {$t->purchaseAccount->name}" : null,
                    'is_active' => (bool) $t->is_active,
                ])
            : collect();

        $assetCategories = $company && Schema::hasTable('asset_categories')
            ? AssetCategory::where('company_id', $company->id)
                ->with(['assetAccount:id,number,name', 'depreciationAccount:id,number,name', 'expenseAccount:id,number,name', 'journal:id,code,name'])
                ->orderBy('code')
                ->get()
                ->map(fn (AssetCategory $c) => [
                    'id' => $c->id,
                    'code' => $c->code,
                    'name' => $c->name,
                    'depreciation_method' => $c->depreciation_method,
                    'useful_life_months' => $c->useful_life_months,
                    'account_asset_id' => $c->account_asset_id,
                    'account_asset_label' => $c->assetAccount ? "{$c->assetAccount->number} — {$c->assetAccount->name}" : null,
                    'account_depreciation_id' => $c->account_depreciation_id,
                    'account_depreciation_label' => $c->depreciationAccount ? "{$c->depreciationAccount->number} — {$c->depreciationAccount->name}" : null,
                    'account_expense_id' => $c->account_expense_id,
                    'account_expense_label' => $c->expenseAccount ? "{$c->expenseAccount->number} — {$c->expenseAccount->name}" : null,
                    'journal_id' => $c->journal_id,
                    'journal_label' => $c->journal ? "{$c->journal->code} — {$c->journal->name}" : null,
                    'is_active' => (bool) $c->is_active,
                ])
            : collect();

        $paymentMethods = $company && Schema::hasTable('payment_methods')
            ? PaymentMethod::where('company_id', $company->id)
                ->with(['journal:id,code,name', 'account:id,number,name'])
                ->orderBy('code')
                ->get()
                ->map(fn (PaymentMethod $pm) => [
                    'id' => $pm->id,
                    'code' => $pm->code,
                    'name' => $pm->name,
                    'type' => $pm->type,
                    'journal_id' => $pm->journal_id,
                    'journal_label' => $pm->journal ? "{$pm->journal->code} — {$pm->journal->name}" : null,
                    'account_id' => $pm->account_id,
                    'account_label' => $pm->account ? "{$pm->account->number} — {$pm->account->name}" : null,
                    'is_active' => (bool) $pm->is_active,
                ])
            : collect();

        return Inertia::render('Accounting/Index', [
            'accounts' => $accounts,
            'journals' => $journals,
            'fiscalYears' => $fiscalYears,
            'periods' => $periods,
            'entries' => $entryData,
            'taxes' => $taxes,
            'assetCategories' => $assetCategories,
            'paymentMethods' => $paymentMethods,
            'activeJournalId' => $activeJournalId === null ? null : (int) $activeJournalId,
            'focusedEntryId' => $focusedEntryId === null ? null : (int) $focusedEntryId,
            'chartAccount' => $chart ? ['id' => $chart->id, 'name' => $chart->name] : null,
            'initialTab' => $request->query('tab', 'ecritures'),
            'canCreateAccounting' => $request->user()->can('create', AccountingEntry::class),
        ]);
    }

    public function createEcriture(Request $request)
    {
        $this->authorize('create', AccountingEntry::class);
        $company = app()->bound('current_company') ? app('current_company') : null;

        $journals = $company ? Journal::where('company_id', $company->id)->active()->get() : collect();
        $accounts = $company ? Account::where('company_id', $company->id)->active()->orderBy('number')->get() : collect();

        return Inertia::render('Accounting/CreateEcriture', [
            'journals' => $journals,
            'accounts' => $accounts,
            'activeTab' => 'ecritures',
        ]);
    }

    public function storeEcriture(StoreAccountingEntryRequest $request)
    {
        $company = app()->bound('current_company') ? app('current_company') : null;

        if (!$company) {
            return back()->withErrors(['error' => 'Aucune entreprise active sélectionnée.']);
        }

        $data = $request->validated();

        $entry = DB::transaction(function () use ($company, $data) {
            $entry = JournalEntry::create([
                'company_id' => $company->id,
                'journal_id' => $data['journal_id'],
                'reference' => $data['reference'] ?? null,
                'entry_date' => $data['entry_date'],
                'description' => $data['description'],
                'status' => 'draft',
            ]);

            foreach ($data['lines'] as $line) {
                JournalItem::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $line['account_id'],
                    'description' => $line['description'] ?? null,
                    'debit' => $line['debit'] ?? 0,
                    'credit' => $line['credit'] ?? 0,
                ]);
            }

            return $entry;
        });

        if ($request->boolean('validate_immediately')) {
            try {
                $entry->validateAndPost();
            } catch (\Exception $e) {
                return back()->withErrors(['error' => $e->getMessage()]);
            }
        }

        return redirect()->route('accounting.index')
            ->with('success', 'Écriture comptable créée avec succès.');
    }

    public function validateEcriture(Request $request, JournalEntry $entry)
    {
        $this->authorize('create', AccountingEntry::class);
        $this->authorizeEntryCompany($entry);

        try {
            $entry->validateAndPost();
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Écriture validée.');
    }

    public function reverseEcriture(Request $request, JournalEntry $entry)
    {
        $this->authorize('create', AccountingEntry::class);
        $this->authorizeEntryCompany($entry);

        $data = $request->validate(['reason' => 'required|string|max:500']);

        if ($entry->status !== 'posted') {
            return back()->with('error', 'Seules les écritures validées peuvent être contre-passées.');
        }

        DB::transaction(function () use ($entry, $data) {
            $reversal = JournalEntry::create([
                'company_id' => $entry->company_id,
                'journal_id' => $entry->journal_id,
                'reference' => 'EXT-' . ($entry->reference ?? $entry->id),
                'entry_date' => now()->toDateString(),
                'description' => "Contre-passation de {$entry->description} : {$data['reason']}",
                'status' => 'draft',
                'source_type' => JournalEntry::class,
                'source_id' => $entry->id,
            ]);

            foreach ($entry->items as $line) {
                JournalItem::create([
                    'journal_entry_id' => $reversal->id,
                    'account_id' => $line->account_id,
                    'description' => $line->description,
                    'debit' => $line->credit,
                    'credit' => $line->debit,
                ]);
            }

            $reversal->validateAndPost();
            $entry->update(['status' => 'cancelled']);
        });

        return back()->with('success', 'Écriture contre-passée avec succès.');
    }

    protected function authorizeEntryCompany(JournalEntry $entry): void
    {
        $company = app()->bound('current_company') ? app('current_company') : null;

        if (!$company || $entry->company_id !== $company->id) {
            abort(403, "Cette écriture n'appartient pas à l'entreprise active.");
        }
    }

    public function planComptable(Request $request)
    {
        $company = app()->bound('current_company') ? app('current_company') : null;
        $accounts = $company ? Account::where('company_id', $company->id)
            ->orderBy('number')->get() : collect();
        return Inertia::render('Accounting/PlanComptable', ['accounts' => $accounts, 'activeTab' => 'plan']);
    }

    public function journaux(Request $request)
    {
        $company = app()->bound('current_company') ? app('current_company') : null;
        $journals = $company ? Journal::where('company_id', $company->id)->get() : collect();
        return Inertia::render('Accounting/Journaux', ['journals' => $journals, 'activeTab' => 'journaux']);
    }

    public function balance(Request $request)
    {
        return Inertia::render('Accounting/Balance', ['activeTab' => 'balance']);
    }

    public function grandLivre(Request $request)
    {
        $this->authorize('viewAny', AccountingEntry::class);
        $company = app()->bound('current_company') ? app('current_company') : null;

        $filters = $request->validate([
            'account_id' => ['nullable', 'integer', 'min:1'],
            'journal_id' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'status' => ['nullable', 'in:posted,all,draft'],
            'export' => ['nullable', 'in:csv'],
        ]);

        $statusFilter = $filters['status'] ?? 'posted';
        $accountId = isset($filters['account_id']) ? (int) $filters['account_id'] : null;
        $journalId = isset($filters['journal_id']) ? (int) $filters['journal_id'] : null;
        $dateFrom = $filters['date_from'] ?? null;
        $dateTo = $filters['date_to'] ?? null;

        $accounts = $company
            ? Account::where('company_id', $company->id)
                ->orderBy('number')
                ->get(['id', 'number', 'name', 'class_number'])
            : collect();
        $journals = $company
            ? Journal::where('company_id', $company->id)
                ->orderBy('code')
                ->get(['id', 'code', 'name'])
            : collect();

        $ledgerAccounts = [];
        $summary = [
            'opening_balance' => 0.0,
            'total_debit' => 0.0,
            'total_credit' => 0.0,
            'closing_balance' => 0.0,
            'movements_count' => 0,
            'accounts_count' => 0,
        ];

        if ($company) {
            if ($accountId !== null && ! $accounts->contains('id', $accountId)) {
                abort(404, 'Compte introuvable dans cette entreprise.');
            }
            if ($journalId !== null && ! $journals->contains('id', $journalId)) {
                abort(404, 'Journal introuvable dans cette entreprise.');
            }

            $baseQuery = fn () => DB::table('journal_items')
                ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
                ->join('accounts', 'journal_items.account_id', '=', 'accounts.id')
                ->join('journals', 'journal_entries.journal_id', '=', 'journals.id')
                ->where('journal_entries.company_id', $company->id)
                ->where('accounts.company_id', $company->id)
                ->when($statusFilter === 'posted', fn ($q) => $q->where('journal_entries.status', 'posted'))
                ->when($statusFilter === 'draft', fn ($q) => $q->where('journal_entries.status', 'draft'))
                ->when($statusFilter === 'all', fn ($q) => $q->where('journal_entries.status', '!=', 'cancelled'))
                ->when($accountId !== null, fn ($q) => $q->where('journal_items.account_id', $accountId))
                ->when($journalId !== null, fn ($q) => $q->where('journal_entries.journal_id', $journalId));

            $openingBalances = [];
            if ($dateFrom) {
                $openingRows = $baseQuery()
                    ->where('journal_entries.entry_date', '<', $dateFrom)
                    ->groupBy('journal_items.account_id')
                    ->select(
                        'journal_items.account_id',
                        DB::raw('COALESCE(SUM(journal_items.debit - journal_items.credit), 0) as opening_balance'),
                    )
                    ->get();

                foreach ($openingRows as $row) {
                    $openingBalances[(int) $row->account_id] = round((float) $row->opening_balance, 2);
                }
            }

            $movements = $baseQuery()
                ->when($dateFrom, fn ($q) => $q->where('journal_entries.entry_date', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->where('journal_entries.entry_date', '<=', $dateTo))
                ->orderBy('accounts.number')
                ->orderBy('journal_entries.entry_date')
                ->orderBy('journal_entries.id')
                ->orderBy('journal_items.id')
                ->get([
                    'journal_items.id as item_id',
                    'journal_items.account_id',
                    'accounts.number as account_number',
                    'accounts.name as account_name',
                    'journal_entries.id as entry_id',
                    'journal_entries.entry_date',
                    'journal_entries.reference',
                    'journal_entries.description as entry_description',
                    'journal_entries.status as entry_status',
                    'journals.code as journal_code',
                    'journal_items.description as item_description',
                    'journal_items.debit',
                    'journal_items.credit',
                ]);

            $grouped = $movements->groupBy('account_id');
            $accountIds = collect(array_keys($openingBalances))
                ->merge($grouped->keys()->map(fn ($id) => (int) $id))
                ->unique()
                ->values();

            $targetAccounts = $accounts
                ->whereIn('id', $accountIds)
                ->sortBy('number')
                ->values();

            foreach ($targetAccounts as $acc) {
                $opening = $openingBalances[$acc->id] ?? 0.0;
                $running = $opening;
                $accountDebit = 0.0;
                $accountCredit = 0.0;
                $rows = [];

                foreach ($grouped->get($acc->id, collect()) as $m) {
                    $debit = round((float) $m->debit, 2);
                    $credit = round((float) $m->credit, 2);
                    $running = round($running + $debit - $credit, 2);
                    $accountDebit += $debit;
                    $accountCredit += $credit;

                    $rows[] = [
                        'id' => (int) $m->item_id,
                        'entry_id' => (int) $m->entry_id,
                        'entry_date' => substr((string) $m->entry_date, 0, 10),
                        'journal_code' => $m->journal_code,
                        'reference' => $m->reference,
                        'description' => $m->item_description ?: $m->entry_description,
                        'status' => $m->entry_status,
                        'debit' => $debit,
                        'credit' => $credit,
                        'running_balance' => $running,
                    ];
                }

                $accountDebit = round($accountDebit, 2);
                $accountCredit = round($accountCredit, 2);

                if (empty($rows) && abs($opening) < 0.005) {
                    continue;
                }

                $ledgerAccounts[] = [
                    'account_id' => $acc->id,
                    'account_number' => $acc->number,
                    'account_name' => $acc->name,
                    'opening_balance' => $opening,
                    'total_debit' => $accountDebit,
                    'total_credit' => $accountCredit,
                    'closing_balance' => $running,
                    'movements' => $rows,
                ];

                $summary['opening_balance'] = round($summary['opening_balance'] + $opening, 2);
                $summary['total_debit'] = round($summary['total_debit'] + $accountDebit, 2);
                $summary['total_credit'] = round($summary['total_credit'] + $accountCredit, 2);
                $summary['closing_balance'] = round($summary['closing_balance'] + $running, 2);
                $summary['movements_count'] += count($rows);
            }

            $summary['accounts_count'] = count($ledgerAccounts);
        }

        if (($filters['export'] ?? null) === 'csv') {
            $csvCell = static function (mixed $value): string {
                $text = (string) ($value ?? '');
                if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                    return "'" . $text;
                }
                return $text;
            };

            return response()->streamDownload(function () use ($ledgerAccounts, $csvCell): void {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['compte', 'intitule', 'date', 'journal', 'reference', 'libelle', 'debit', 'credit', 'solde'], ',', '"', '', "\r\n");
                foreach ($ledgerAccounts as $ledger) {
                    if (abs($ledger['opening_balance']) >= 0.005) {
                        fputcsv($out, [
                            $csvCell($ledger['account_number']),
                            $csvCell($ledger['account_name']),
                            '',
                            '',
                            'SOLDE-OUV',
                            'Solde à nouveau',
                            '0.00',
                            '0.00',
                            number_format($ledger['opening_balance'], 2, '.', ''),
                        ], ',', '"', '', "\r\n");
                    }
                    foreach ($ledger['movements'] as $row) {
                        fputcsv($out, [
                            $csvCell($ledger['account_number']),
                            $csvCell($ledger['account_name']),
                            $csvCell($row['entry_date']),
                            $csvCell($row['journal_code']),
                            $csvCell($row['reference']),
                            $csvCell($row['description']),
                            number_format($row['debit'], 2, '.', ''),
                            number_format($row['credit'], 2, '.', ''),
                            number_format($row['running_balance'], 2, '.', ''),
                        ], ',', '"', '', "\r\n");
                    }
                }
                fclose($out);
            }, 'grand-livre-' . now()->format('Y-m-d') . '.csv', [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }

        return Inertia::render('Accounting/GrandLivre', [
            'activeTab' => 'grand-livre',
            'accounts' => $accounts->map(fn ($a) => [
                'id' => $a->id,
                'number' => $a->number,
                'name' => $a->name,
            ])->values(),
            'journals' => $journals->map(fn ($j) => [
                'id' => $j->id,
                'code' => $j->code,
                'name' => $j->name,
            ])->values(),
            'filters' => [
                'account_id' => $accountId ? (string) $accountId : '',
                'journal_id' => $journalId ? (string) $journalId : '',
                'date_from' => $dateFrom ?? '',
                'date_to' => $dateTo ?? '',
                'status' => $statusFilter,
            ],
            'ledgerAccounts' => $ledgerAccounts,
            'summary' => $summary,
        ]);
    }

    /**
     * Espace dédié d'un journal comptable (logique Odoo v19 : vue pièces du journal + saisie adaptée).
     */
    public function showJournal(Request $request, Journal $journal)
    {
        $this->authorize('viewAny', AccountingEntry::class);
        $company = app()->bound('current_company') ? app('current_company') : null;
        if (! $company || $journal->company_id !== $company->id) {
            abort(403, "Ce journal n'appartient pas à l'entreprise active.");
        }

        $entries = JournalEntry::where('company_id', $company->id)
            ->where('journal_id', $journal->id)
            ->with(['items.account:id,number,name'])
            ->latest('entry_date')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $entryData = $entries->through(fn (JournalEntry $e) => [
            'id' => $e->id,
            'entry_date' => $e->entry_date->toDateString(),
            'reference' => $e->reference,
            'description' => $e->description,
            'status' => $e->status,
            'total_debit' => (float) $e->items->sum('debit'),
            'total_credit' => (float) $e->items->sum('credit'),
            'lines' => $e->items->map(fn (JournalItem $item) => [
                'id' => $item->id,
                'account_number' => $item->account?->number,
                'account_name' => $item->account?->name,
                'description' => $item->description,
                'debit' => (float) $item->debit,
                'credit' => (float) $item->credit,
            ])->values(),
        ]);

        $accounts = Account::where('company_id', $company->id)
            ->where('is_active', true)
            ->orderBy('number')
            ->get(['id', 'number', 'name', 'class_number', 'type']);

        $taxes = Schema::hasTable('taxes')
            ? Tax::where('company_id', $company->id)
                ->where('is_active', true)
                ->with('rates')
                ->orderBy('code')
                ->get()
                ->map(fn (Tax $t) => [
                    'id' => $t->id,
                    'code' => $t->code,
                    'name' => $t->name,
                    'scope' => $t->scope,
                    'rate' => (float) ($t->rates->sortByDesc('effective_from')->first()?->rate ?? 0),
                    'sales_account_id' => $t->sales_account_id,
                    'purchase_account_id' => $t->purchase_account_id,
                ])
            : collect();

        $clients = Schema::hasTable('clients')
            ? Client::where('company_id', $company->id)->orderBy('name')->get(['id', 'name'])
            : collect();

        $suppliers = Schema::hasTable('suppliers')
            ? Supplier::where('company_id', $company->id)->orderBy('name')->get(['id', 'name'])
            : collect();

        $paymentMethods = Schema::hasTable('payment_methods')
            ? PaymentMethod::where('company_id', $company->id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'type', 'journal_id', 'account_id'])
            : collect();

        return Inertia::render('Accounting/JournalWorkspace', [
            'journal' => [
                'id' => $journal->id,
                'code' => $journal->code,
                'name' => $journal->name,
                'type' => $journal->type,
                'default_account_id' => $journal->default_account_id,
                'next_number_pattern' => $journal->next_number_pattern,
            ],
            'entries' => $entryData,
            'accounts' => $accounts,
            'taxes' => $taxes,
            'clients' => $clients,
            'suppliers' => $suppliers,
            'paymentMethods' => $paymentMethods,
            'canCreateAccounting' => $request->user()->can('create', AccountingEntry::class),
        ]);
    }

    /**
     * Enregistre une pièce comptable / facture / règlement directement depuis un journal spécifique (Odoo v19).
     */
    public function storeJournalPiece(Request $request, Journal $journal)
    {
        $this->authorize('create', AccountingEntry::class);
        $company = app()->bound('current_company') ? app('current_company') : null;
        if (! $company || $journal->company_id !== $company->id) {
            abort(403, "Ce journal n'appartient pas à l'entreprise active.");
        }

        $mode = $request->input('mode', 'od');
        if (! in_array($mode, ['invoice', 'payment', 'od'], true)) {
            abort(422, 'Mode de saisie invalide.');
        }

        $entryDate = $request->validate([
            'entry_date' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:500'],
            'validate_immediately' => ['boolean'],
        ]);

        $builtLines = [];
        $description = trim((string) ($entryDate['description'] ?? ''));

        if ($mode === 'invoice') {
            $payload = $request->validate([
                'partner_name' => ['required', 'string', 'max:255'],
                'partner_account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('company_id', $company->id)],
                'due_date' => ['nullable', 'date'],
                'lines' => ['required', 'array', 'min:1'],
                'lines.*.description' => ['required', 'string', 'max:255'],
                'lines.*.account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('company_id', $company->id)],
                'lines.*.quantity' => ['required', 'numeric', 'min:0.01'],
                'lines.*.unit_price' => ['required', 'numeric', 'min:0.01'],
                'lines.*.tax_id' => ['nullable', 'integer', Rule::exists('taxes', 'id')->where('company_id', $company->id)],
            ]);

            $isSale = $journal->type === 'sale';
            $totalTtc = 0.0;
            $taxBuckets = [];

            foreach ($payload['lines'] as $line) {
                $ht = round((float) $line['quantity'] * (float) $line['unit_price'], 2);
                $totalTtc += $ht;

                $builtLines[] = [
                    'account_id' => (int) $line['account_id'],
                    'description' => $line['description'] . ' — ' . $payload['partner_name'],
                    'debit' => $isSale ? 0.0 : $ht,
                    'credit' => $isSale ? $ht : 0.0,
                ];

                if (! empty($line['tax_id'])) {
                    $tax = Tax::where('company_id', $company->id)->with('rates')->find($line['tax_id']);
                    if ($tax) {
                        $rate = (float) ($tax->rates->sortByDesc('effective_from')->first()?->rate ?? 0);
                        $taxAmount = round($ht * ($rate / 100), 2);
                        if ($taxAmount > 0) {
                            $totalTtc += $taxAmount;
                            $taxAccountId = $isSale
                                ? ($tax->sales_account_id ?: Account::where('company_id', $company->id)->where('number', 'like', '443%')->value('id'))
                                : ($tax->purchase_account_id ?: Account::where('company_id', $company->id)->where('number', 'like', '445%')->value('id'));

                            if (! $taxAccountId) {
                                return back()->withErrors(['error' => "Aucun compte comptable de taxe configuré pour {$tax->name}."]);
                            }
                            $key = $taxAccountId . ':' . $tax->code;
                            $taxBuckets[$key] = [
                                'account_id' => (int) $taxAccountId,
                                'description' => "{$tax->name} ({$rate}%) — {$payload['partner_name']}",
                                'amount' => round(($taxBuckets[$key]['amount'] ?? 0) + $taxAmount, 2),
                            ];
                        }
                    }
                }
            }

            foreach ($taxBuckets as $bucket) {
                $builtLines[] = [
                    'account_id' => $bucket['account_id'],
                    'description' => $bucket['description'],
                    'debit' => $isSale ? 0.0 : $bucket['amount'],
                    'credit' => $isSale ? $bucket['amount'] : 0.0,
                ];
            }

            $totalTtc = round($totalTtc, 2);
            $builtLines[] = [
                'account_id' => (int) $payload['partner_account_id'],
                'description' => ($isSale ? 'Facture client ' : 'Facture fournisseur ') . $payload['partner_name'],
                'debit' => $isSale ? $totalTtc : 0.0,
                'credit' => $isSale ? 0.0 : $totalTtc,
            ];

            if ($description === '') {
                $description = ($isSale ? 'Facture client — ' : 'Facture fournisseur — ') . $payload['partner_name'];
            }
        } elseif ($mode === 'payment') {
            $payload = $request->validate([
                'operation_type' => ['required', 'in:in,out,transfer'],
                'treasury_account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('company_id', $company->id)],
                'counterpart_account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('company_id', $company->id)],
                'partner_name' => ['nullable', 'string', 'max:255'],
                'amount' => ['required', 'numeric', 'min:0.01'],
            ]);

            $amount = round((float) $payload['amount'], 2);
            $isInbound = $payload['operation_type'] === 'in';
            $partnerSuffix = ! empty($payload['partner_name']) ? ' — ' . $payload['partner_name'] : '';
            $opLabel = match ($payload['operation_type']) {
                'in' => 'Encaissement',
                'out' => 'Décaissement',
                'transfer' => 'Virement interne',
            };

            if ($description === '') {
                $description = $opLabel . $partnerSuffix;
            }

            $builtLines[] = [
                'account_id' => (int) $payload['treasury_account_id'],
                'description' => $description,
                'debit' => $isInbound ? $amount : 0.0,
                'credit' => $isInbound ? 0.0 : $amount,
            ];
            $builtLines[] = [
                'account_id' => (int) $payload['counterpart_account_id'],
                'description' => $description,
                'debit' => $isInbound ? 0.0 : $amount,
                'credit' => $isInbound ? $amount : 0.0,
            ];
        } else {
            $payload = $request->validate([
                'lines' => ['required', 'array', 'min:2'],
                'lines.*.account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('company_id', $company->id)],
                'lines.*.description' => ['nullable', 'string', 'max:255'],
                'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
                'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
            ]);

            $sumDebit = 0.0;
            $sumCredit = 0.0;
            foreach ($payload['lines'] as $line) {
                $d = round((float) ($line['debit'] ?? 0), 2);
                $c = round((float) ($line['credit'] ?? 0), 2);
                $sumDebit += $d;
                $sumCredit += $c;
                $builtLines[] = [
                    'account_id' => (int) $line['account_id'],
                    'description' => $line['description'] ?? $description,
                    'debit' => $d,
                    'credit' => $c,
                ];
            }

            if (abs($sumDebit - $sumCredit) > 0.01) {
                return back()->withErrors(['error' => "L'écriture doit être équilibrée (Débit {$sumDebit} ≠ Crédit {$sumCredit})."]);
            }

            if ($description === '') {
                $description = "Pièce {$journal->code} du {$entryDate['entry_date']}";
            }
        }

        $entry = DB::transaction(function () use ($company, $journal, $entryDate, $description, $builtLines) {
            $ref = trim((string) ($entryDate['reference'] ?? ''));
            if ($ref === '') {
                $ref = $journal->generateNextNumber();
            }

            $entry = JournalEntry::create([
                'company_id' => $company->id,
                'journal_id' => $journal->id,
                'reference' => $ref,
                'entry_date' => $entryDate['entry_date'],
                'description' => $description,
                'status' => 'draft',
            ]);

            foreach ($builtLines as $line) {
                JournalItem::create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $line['account_id'],
                    'description' => $line['description'],
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                ]);
            }

            return $entry;
        });

        if ($request->boolean('validate_immediately')) {
            try {
                $entry->validateAndPost();
            } catch (\Exception $e) {
                return back()->withErrors(['error' => $e->getMessage()]);
            }
        }

        return back()->with('success', "Pièce comptable {$entry->reference} enregistrée dans {$journal->code}.");
    }

    /**
     * Onglet Analyse : Bilan SYSCOHADA, Compte de résultat, Grand livre, Balance générale, Livre des tiers & impressions.
     */
    public function analyse(Request $request, SyscohadaComplianceService $compliance)
    {
        $this->authorize('viewAny', AccountingEntry::class);
        $company = app()->bound('current_company') ? app('current_company') : null;

        $filters = $request->validate([
            'tab' => ['nullable', 'in:bilan,resultat,grand_livre,balance,tiers,ratios'],
            'account_id' => ['nullable', 'integer', 'min:1'],
            'journal_id' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'status' => ['nullable', 'in:posted,all,draft'],
            'prefix' => ['nullable', 'in:411,401'],
        ]);

        $statusFilter = $filters['status'] ?? 'posted';
        $accountId = isset($filters['account_id']) ? (int) $filters['account_id'] : null;
        $journalId = isset($filters['journal_id']) ? (int) $filters['journal_id'] : null;
        $dateFrom = $filters['date_from'] ?? null;
        $dateTo = $filters['date_to'] ?? null;
        $prefix = $filters['prefix'] ?? '411';

        $accounts = $company
            ? Account::where('company_id', $company->id)->orderBy('number')->get(['id', 'number', 'name', 'class_number'])
            : collect();
        $journals = $company
            ? Journal::where('company_id', $company->id)->orderBy('code')->get(['id', 'code', 'name'])
            : collect();

        $ledgerAccounts = [];
        $ledgerSummary = [
            'opening_balance' => 0.0,
            'total_debit' => 0.0,
            'total_credit' => 0.0,
            'closing_balance' => 0.0,
            'movements_count' => 0,
            'accounts_count' => 0,
        ];
        $trialBalance = [];
        $trialTotals = ['debit' => 0.0, 'credit' => 0.0, 'solde_debiteur' => 0.0, 'solde_crediteur' => 0.0];
        $liasse = null;
        $thirdPartyItems = [];
        $agedBalance = null;

        if ($company) {
            $liasse = $compliance->syscohadaLiasse($company);
            $thirdPartyItems = $compliance->thirdPartyItems($company, $prefix);
            $agedBalance = $compliance->agedBalance($company, $dateTo ?: now()->toDateString());

            // Balance générale
            $balanceRows = DB::table('journal_items')
                ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
                ->join('accounts', 'journal_items.account_id', '=', 'accounts.id')
                ->where('journal_entries.company_id', $company->id)
                ->where('accounts.company_id', $company->id)
                ->when($statusFilter === 'posted', fn ($q) => $q->where('journal_entries.status', 'posted'))
                ->when($statusFilter === 'draft', fn ($q) => $q->where('journal_entries.status', 'draft'))
                ->when($statusFilter === 'all', fn ($q) => $q->where('journal_entries.status', '!=', 'cancelled'))
                ->when($dateFrom, fn ($q) => $q->where('journal_entries.entry_date', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->where('journal_entries.entry_date', '<=', $dateTo))
                ->groupBy('accounts.id', 'accounts.number', 'accounts.name', 'accounts.class_number')
                ->orderBy('accounts.number')
                ->get([
                    'accounts.id as account_id',
                    'accounts.number',
                    'accounts.name',
                    'accounts.class_number',
                    DB::raw('COALESCE(SUM(journal_items.debit), 0) as total_debit'),
                    DB::raw('COALESCE(SUM(journal_items.credit), 0) as total_credit'),
                ]);

            foreach ($balanceRows as $row) {
                $d = round((float) $row->total_debit, 2);
                $c = round((float) $row->total_credit, 2);
                $diff = round($d - $c, 2);
                $sd = $diff > 0 ? $diff : 0.0;
                $sc = $diff < 0 ? abs($diff) : 0.0;
                $trialBalance[] = [
                    'account_id' => (int) $row->account_id,
                    'number' => $row->number,
                    'name' => $row->name,
                    'class_number' => (int) $row->class_number,
                    'debit' => $d,
                    'credit' => $c,
                    'solde_debiteur' => $sd,
                    'solde_crediteur' => $sc,
                ];
                $trialTotals['debit'] = round($trialTotals['debit'] + $d, 2);
                $trialTotals['credit'] = round($trialTotals['credit'] + $c, 2);
                $trialTotals['solde_debiteur'] = round($trialTotals['solde_debiteur'] + $sd, 2);
                $trialTotals['solde_crediteur'] = round($trialTotals['solde_crediteur'] + $sc, 2);
            }

            // Grand livre
            $movements = DB::table('journal_items')
                ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
                ->join('accounts', 'journal_items.account_id', '=', 'accounts.id')
                ->join('journals', 'journal_entries.journal_id', '=', 'journals.id')
                ->where('journal_entries.company_id', $company->id)
                ->where('accounts.company_id', $company->id)
                ->when($statusFilter === 'posted', fn ($q) => $q->where('journal_entries.status', 'posted'))
                ->when($statusFilter === 'draft', fn ($q) => $q->where('journal_entries.status', 'draft'))
                ->when($statusFilter === 'all', fn ($q) => $q->where('journal_entries.status', '!=', 'cancelled'))
                ->when($accountId !== null, fn ($q) => $q->where('journal_items.account_id', $accountId))
                ->when($journalId !== null, fn ($q) => $q->where('journal_entries.journal_id', $journalId))
                ->when($dateFrom, fn ($q) => $q->where('journal_entries.entry_date', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->where('journal_entries.entry_date', '<=', $dateTo))
                ->orderBy('accounts.number')
                ->orderBy('journal_entries.entry_date')
                ->orderBy('journal_entries.id')
                ->orderBy('journal_items.id')
                ->get([
                    'journal_items.id as item_id',
                    'journal_items.account_id',
                    'accounts.number as account_number',
                    'accounts.name as account_name',
                    'journal_entries.id as entry_id',
                    'journal_entries.entry_date',
                    'journal_entries.reference',
                    'journal_entries.description as entry_description',
                    'journal_entries.status as entry_status',
                    'journals.code as journal_code',
                    'journal_items.description as item_description',
                    'journal_items.debit',
                    'journal_items.credit',
                ]);

            $grouped = $movements->groupBy('account_id');
            foreach ($accounts->whereIn('id', $grouped->keys())->sortBy('number') as $acc) {
                $running = 0.0;
                $accDebit = 0.0;
                $accCredit = 0.0;
                $rows = [];
                foreach ($grouped->get($acc->id, collect()) as $m) {
                    $d = round((float) $m->debit, 2);
                    $c = round((float) $m->credit, 2);
                    $running = round($running + $d - $c, 2);
                    $accDebit += $d;
                    $accCredit += $c;
                    $rows[] = [
                        'id' => (int) $m->item_id,
                        'entry_id' => (int) $m->entry_id,
                        'entry_date' => substr((string) $m->entry_date, 0, 10),
                        'journal_code' => $m->journal_code,
                        'reference' => $m->reference,
                        'description' => $m->item_description ?: $m->entry_description,
                        'status' => $m->entry_status,
                        'debit' => $d,
                        'credit' => $c,
                        'running_balance' => $running,
                    ];
                }
                $ledgerAccounts[] = [
                    'account_id' => $acc->id,
                    'account_number' => $acc->number,
                    'account_name' => $acc->name,
                    'opening_balance' => 0.0,
                    'total_debit' => round($accDebit, 2),
                    'total_credit' => round($accCredit, 2),
                    'closing_balance' => $running,
                    'movements' => $rows,
                ];
                $ledgerSummary['total_debit'] = round($ledgerSummary['total_debit'] + $accDebit, 2);
                $ledgerSummary['total_credit'] = round($ledgerSummary['total_credit'] + $accCredit, 2);
                $ledgerSummary['closing_balance'] = round($ledgerSummary['closing_balance'] + $running, 2);
                $ledgerSummary['movements_count'] += count($rows);
            }
            $ledgerSummary['accounts_count'] = count($ledgerAccounts);
        }

        return Inertia::render('Accounting/Analyse', [
            'initialTab' => $filters['tab'] ?? 'bilan',
            'companyName' => $company?->name ?? 'Entreprise',
            'currency' => $company?->currency ?? 'XOF',
            'accounts' => $accounts->map(fn ($a) => ['id' => $a->id, 'number' => $a->number, 'name' => $a->name])->values(),
            'journals' => $journals->map(fn ($j) => ['id' => $j->id, 'code' => $j->code, 'name' => $j->name])->values(),
            'filters' => [
                'account_id' => $accountId ? (string) $accountId : '',
                'journal_id' => $journalId ? (string) $journalId : '',
                'date_from' => $dateFrom ?? '',
                'date_to' => $dateTo ?? '',
                'status' => $statusFilter,
                'prefix' => $prefix,
            ],
            'liasse' => $liasse,
            'trialBalance' => $trialBalance,
            'trialTotals' => $trialTotals,
            'ledgerAccounts' => $ledgerAccounts,
            'ledgerSummary' => $ledgerSummary,
            'thirdPartyItems' => $thirdPartyItems,
            'agedBalance' => $agedBalance,
        ]);
    }
}
