<?php
namespace App\Http\Controllers\Inertia;

use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\StoreAccountingEntryRequest;
use App\Modules\Accounting\Models\AccountingEntry;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\FiscalYear;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalItem;
use App\Modules\Accounting\Models\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ComptabiliteController extends Controller
{
    public function ecritures(Request $request)
    {
        $this->authorize('viewAny', AccountingEntry::class);
        $company = app()->bound('current_company') ? app('current_company') : null;

        $entriesQuery = $company ? JournalEntry::where('company_id', $company->id)
            ->with(['journal', 'items']) : null;
        $focusedEntryId = $request->validate([
            'entry_id' => ['nullable', 'integer', 'min:1'],
        ])['entry_id'] ?? null;

        if ($entriesQuery && $focusedEntryId !== null) {
            $entriesQuery->whereKey($focusedEntryId);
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

        $journals = $company ? Journal::where('company_id', $company->id)
            ->orderBy('code')->get()
            ->map(fn ($j) => [
                'id' => $j->id, 'code' => $j->code, 'name' => $j->name,
                'type' => $j->type, 'is_active' => (bool) $j->is_active,
            ]) : collect();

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

        return Inertia::render('Accounting/Index', [
            'accounts' => $accounts,
            'journals' => $journals,
            'fiscalYears' => $fiscalYears,
            'periods' => $periods,
            'entries' => $entryData,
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
}
