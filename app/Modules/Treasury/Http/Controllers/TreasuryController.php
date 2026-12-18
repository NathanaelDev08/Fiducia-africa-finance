<?php
namespace App\Modules\Treasury\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\JournalItem;
use App\Modules\Treasury\Models\BankStatement;
use App\Modules\Treasury\Models\BankStatementLine;
use App\Modules\Treasury\Models\CashRegister;
use App\Modules\Treasury\Models\CashTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class TreasuryController extends Controller
{
    public function __construct()
    {
        $this->middleware('module:treasury');
    }

    protected function company(Request $request): Company
    { return $this->currentCompany($request); }

    public function index(Request $request)
    {
        $company = $this->company($request);

        $statements = BankStatement::where('company_id', $company->id)
            ->withCount(['lines', 'lines as matched_count' => fn ($q) => $q->where('status', 'matched')])
            ->orderByDesc('period_start')->get()
            ->map(fn ($s) => [
                'id'=>$s->id,
                'account'=>$s->account?->number ?? '521',
                'period_start'=>$s->period_start->toDateString(),
                'period_end'=>$s->period_end->toDateString(),
                'opening_balance'=>(float)$s->opening_balance,'closing_balance'=>(float)$s->closing_balance,
                'status'=>$s->status,'lines_count'=>$s->lines_count,'matched_count'=>$s->matched_count,
                    'account_id'=>$s->account_id,
            ]);

        $selectedId = $request->query('statement') ?? ($statements->first()['id'] ?? null);
        $selected = $statements->firstWhere('id', (int) $selectedId);

        $lines = collect(); $unmatchedItems = collect();
        if ($selected) {
            $lines = BankStatementLine::where('bank_statement_id', $selected['id'])->orderBy('transaction_date')->get()
                ->map(fn ($l) => [
                    'id'=>$l->id,'transaction_date'=>$l->transaction_date->toDateString(),'reference'=>$l->reference,
                    'description'=>$l->description,'debit'=>(float)$l->debit,'credit'=>(float)$l->credit,
                    'net'=>(float)$l->debit-(float)$l->credit,'status'=>$l->status,'is_matched'=>!is_null($l->matched_journal_item_id),
                ]);

            $matchedIds = BankStatementLine::whereNotNull('matched_journal_item_id')->pluck('matched_journal_item_id');
            $unmatchedItems = JournalItem::join('journal_entries','journal_items.journal_entry_id','=','journal_entries.id')
                ->join('accounts','journal_items.account_id','=','accounts.id')
                ->where('journal_entries.company_id',$company->id)
                ->where('journal_entries.status','posted')
                ->where('accounts.number','like','52%')
                ->when($selected['account_id'] ?? null, fn ($query, $accountId) => $query->where('journal_items.account_id', $accountId))
                ->whereNotIn('journal_items.id',$matchedIds)
                ->select('journal_items.id','journal_entries.entry_date','journal_entries.reference','journal_items.description','journal_items.debit','journal_items.credit')
                ->orderBy('journal_entries.entry_date')->limit(300)->get()
                ->map(fn ($i) => ['id'=>$i->id,'entry_date'=>is_string($i->entry_date) ? $i->entry_date : $i->entry_date->toDateString(),'reference'=>$i->reference,'description'=>$i->description,'debit'=>(float)$i->debit,'credit'=>(float)$i->credit,'net'=>(float)$i->debit-(float)$i->credit]);

            $lines = $lines->map(function (array $line) use ($unmatchedItems): array {
                if ($line['status'] !== 'unmatched') {
                    return $line + ['suggested_journal_item_id' => null];
                }

                $expectedSide = $line['debit'] > 0 ? 'credit' : 'debit';
                $amount = $line['debit'] > 0 ? $line['debit'] : $line['credit'];
                $ranked = $unmatchedItems
                    ->filter(fn (array $item) => abs($item[$expectedSide] - $amount) < 0.01)
                    ->map(function (array $item) use ($line): array {
                        $days = abs(\Carbon\Carbon::parse($line['transaction_date'])->diffInDays($item['entry_date']));
                        $lineText = mb_strtolower(trim(($line['reference'] ?? '') . ' ' . ($line['description'] ?? '')));
                        $itemText = mb_strtolower(trim(($item['reference'] ?? '') . ' ' . ($item['description'] ?? '')));
                        $referenceMatch = $lineText !== '' && $itemText !== '' && (
                            str_contains($lineText, $itemText) || str_contains($itemText, $lineText)
                        );

                        return ['item' => $item, 'score' => ($days <= 3 ? 10 - $days : -100) + ($referenceMatch ? 20 : 0)];
                    })
                    ->filter(fn (array $candidate) => $candidate['score'] >= 7)
                    ->sortByDesc('score')
                    ->values();

                $uniqueBest = $ranked->count() === 1
                    || ($ranked->count() > 1 && $ranked[0]['score'] > $ranked[1]['score']);

                return $line + ['suggested_journal_item_id' => $uniqueBest ? $ranked[0]['item']['id'] : null];
            });
        }

        $bankAccounts = Account::where('company_id', $company->id)->where('number','like','52%')->get(['id','number','name']);

        $cashRegisters = CashRegister::where('company_id', $company->id)
            ->withCount('transactions')
            ->orderByDesc('period_start')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'period_start' => $r->period_start->toDateString(),
                'period_end' => $r->period_end->toDateString(),
                'opening_balance' => (float) $r->opening_balance,
                'closing_balance' => (float) $r->closing_balance,
                'status' => $r->status,
                'transactions_count' => $r->transactions_count,
            ]);

        $selectedCashId = $request->query('register') ?? ($cashRegisters->first()['id'] ?? null);
        $selectedCash = $cashRegisters->firstWhere('id', (int) $selectedCashId);

        $cashTransactions = collect();
        if ($selectedCash) {
            $cashTransactions = CashTransaction::where('cash_register_id', $selectedCash['id'])
                ->orderBy('transaction_date')
                ->get()
                ->map(fn ($t) => [
                    'id' => $t->id,
                    'transaction_date' => $t->transaction_date->toDateString(),
                    'reference' => $t->reference,
                    'description' => $t->description,
                    'type' => $t->type,
                    'amount' => (float) $t->amount,
                ]);
        }

        return Inertia::render('Treasury/Index', [
            'statements'=>$statements,'selected'=>$selected,'lines'=>$lines,'unmatchedItems'=>$unmatchedItems,
            'bankAccounts'=>$bankAccounts,
            'cashRegisters'=>$cashRegisters,'selectedCash'=>$selectedCash,'cashTransactions'=>$cashTransactions,
            'initialTab'=>$request->query('tab','statements'),
        ]);
    }

    public function storeStatement(Request $request)
    {
        $this->authorizeModulePermission($request, 'can_create');
        $company = $this->company($request);
        $d = $request->validate([
            'account_id' => ['nullable', \Illuminate\Validation\Rule::exists('accounts', 'id')->where('company_id', $company->id)],
            'period_start' => 'required|date',
            'period_end' => 'required|date|after_or_equal:period_start',
            'opening_balance' => 'nullable|numeric',
            'closing_balance' => 'nullable|numeric',
        ]);
        BankStatement::create(['company_id'=>$company->id,'account_id'=>$d['account_id']??null,'period_start'=>$d['period_start'],'period_end'=>$d['period_end'],'opening_balance'=>$d['opening_balance']??0,'closing_balance'=>$d['closing_balance']??0,'status'=>'draft']);
        return back()->with('success', 'Relevé créé.');
    }

    public function importStatement(Request $request)
    {
        $this->authorizeModulePermission($request, 'can_create');
        $company = $this->company($request);
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,ofx,qfx,qif', 'max:5120'],
            'account_id' => ['nullable', \Illuminate\Validation\Rule::exists('accounts', 'id')->where('company_id', $company->id)],
        ]);

        $extension = strtolower($request->file('file')->getClientOriginalExtension());
        if (in_array($extension, ['ofx', 'qfx'], true)) {
            $lines = $this->parseOfx(file_get_contents($request->file('file')->getRealPath()));
        } elseif ($extension === 'qif') {
            $lines = $this->parseQif(file_get_contents($request->file('file')->getRealPath()));
        } else {
            $lines = null;
        }

        if ($lines !== null) {
            if ($lines === []) {
                return back()->with('error', 'Aucune opération valide trouvée dans le fichier.');
            }
            $dates = array_column($lines, 'transaction_date');
            $opening = 0.0;
            $closing = $opening + array_sum(array_map(fn (array $line) => $line['credit'] - $line['debit'], $lines));
            $statement = BankStatement::create([
                'company_id' => $company->id,
                'account_id' => $data['account_id'] ?? null,
                'period_start' => min($dates),
                'period_end' => max($dates),
                'opening_balance' => $opening,
                'closing_balance' => $closing,
                'status' => 'draft',
            ]);
            foreach ($lines as $line) {
                $statement->lines()->create($line);
            }
            activity()->performedOn($statement)->causedBy(auth()->user())
                ->withProperties(['lines_imported' => count($lines), 'format' => $extension])
                ->log('Import relevé bancaire');
            return back()->with('success', count($lines) . ' ligne(s) importée(s).');
        }

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        if (!$handle) {
            return back()->with('error', 'Impossible de lire le fichier.');
        }

        $headers = array_map(fn ($header) => strtolower(trim((string) $header)), fgetcsv($handle) ?: []);
        $dateIndex = $this->findHeaderIndex($headers, ['date', 'transaction_date', 'date_transaction']);
        $referenceIndex = $this->findHeaderIndex($headers, ['reference', 'ref']);
        $descriptionIndex = $this->findHeaderIndex($headers, ['description', 'libelle', 'label']);
        $debitIndex = $this->findHeaderIndex($headers, ['debit', 'withdrawal']);
        $creditIndex = $this->findHeaderIndex($headers, ['credit', 'deposit']);

        if ($dateIndex === null) {
            fclose($handle);
            return back()->with('error', 'La colonne date est obligatoire.');
        }

        $firstDate = null;
        $lastDate = null;
        $opening = 0.0;
        $closing = 0.0;
        $lines = [];

        while (($row = fgetcsv($handle)) !== false) {
            $dateValue = trim((string) ($row[$dateIndex] ?? ''));
            if ($dateValue === '') continue;

            try {
                $date = \Carbon\Carbon::parse(str_replace('/', '-', $dateValue))->toDateString();
            } catch (\Throwable $exception) {
                continue;
            }

            $firstDate ??= $date;
            $lastDate = $date;
            $debit = $this->parseAmount($row[$debitIndex] ?? 0);
            $credit = $this->parseAmount($row[$creditIndex] ?? 0);
            $closing += $credit - $debit;
            $lines[] = [
                'transaction_date' => $date,
                'reference' => $referenceIndex === null ? null : trim((string) ($row[$referenceIndex] ?? '')),
                'description' => $descriptionIndex === null ? null : trim((string) ($row[$descriptionIndex] ?? '')),
                'debit' => $debit,
                'credit' => $credit,
                'status' => 'unmatched',
            ];
        }
        fclose($handle);

        if ($firstDate === null) {
            return back()->with('error', 'Aucune opération valide trouvée dans le fichier.');
        }

        $statement = BankStatement::create([
            'company_id' => $company->id,
            'account_id' => $data['account_id'] ?? null,
            'period_start' => $firstDate,
            'period_end' => $lastDate,
            'opening_balance' => $opening,
            'closing_balance' => $opening + $closing,
            'status' => 'draft',
        ]);

        foreach ($lines as $line) {
            $statement->lines()->create($line);
        }

        activity()->performedOn($statement)->causedBy(auth()->user())
            ->withProperties(['lines_imported' => count($lines)])
            ->log('Import relevé bancaire');

        return back()->with('success', count($lines) . ' ligne(s) importée(s).');
    }

    private function findHeaderIndex(array $headers, array $names): ?int
    {
        foreach ($headers as $index => $header) {
            if (in_array($header, $names, true)) return $index;
        }
        return null;
    }

    private function parseAmount(mixed $value): float
    {
        $normalized = str_replace([' ', "\u{00a0}", ','], ['', '', '.'], trim((string) $value));
        return is_numeric($normalized) ? (float) $normalized : 0.0;
    }

    private function parseOfx(string $content): array
    {
        $lines = [];
        preg_match_all('/<STMTTRN>(.*?)<\\/STMTTRN>/si', $content, $matches);
        foreach ($matches[1] as $block) {
            $date = $this->parseBankDate($this->ofxField($block, 'DTPOSTED'));
            $amount = (float) preg_replace('/[^0-9.\-,]/', '', $this->ofxField($block, 'TRNAMT'));
            if (! $date) {
                continue;
            }
            $lines[] = [
                'transaction_date' => $date,
                'reference' => $this->ofxField($block, 'FITID') ?: null,
                'description' => trim($this->ofxField($block, 'NAME') . ' ' . $this->ofxField($block, 'MEMO')),
                'debit' => $amount < 0 ? abs($amount) : 0,
                'credit' => $amount >= 0 ? $amount : 0,
                'status' => 'unmatched',
            ];
        }
        return $lines;
    }

    private function parseQif(string $content): array
    {
        $lines = [];
        $transaction = [];
        foreach (preg_split('/\R/', str_replace("\r", '', $content)) ?: [] as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }
            if ($line === '^') {
                if (isset($transaction['D'])) {
                    $date = $this->parseBankDate($transaction['D']);
                    $amount = isset($transaction['T']) ? (float) str_replace(',', '.', $transaction['T']) : 0.0;
                    if ($date) {
                        $lines[] = [
                            'transaction_date' => $date,
                            'reference' => $transaction['N'] ?? null,
                            'description' => trim(($transaction['P'] ?? '') . ' ' . ($transaction['M'] ?? '')),
                            'debit' => $amount < 0 ? abs($amount) : 0,
                            'credit' => $amount >= 0 ? $amount : 0,
                            'status' => 'unmatched',
                        ];
                    }
                }
                $transaction = [];
                continue;
            }
            $transaction[substr($line, 0, 1)] = trim(substr($line, 1));
        }
        return $lines;
    }

    private function ofxField(string $block, string $field): string
    {
        if (preg_match('/<' . preg_quote($field, '/') . '>([^<\r\n]+)/i', $block, $match)) {
            return trim($match[1]);
        }
        return '';
    }

    private function parseBankDate(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^(\d{4})(\d{2})(\d{2})/', $value, $match)) {
            return sprintf('%04d-%02d-%02d', $match[1], $match[2], $match[3]);
        }
        foreach (['d/m/Y', 'm/d/Y', 'Y-m-d'] as $format) {
            $parsed = \DateTime::createFromFormat($format, $value);
            if ($parsed) {
                return $parsed->format('Y-m-d');
            }
        }
        return null;
    }

    public function destroyStatement(Request $request, BankStatement $statement)
    {
        $this->authorizeModulePermission($request, 'can_delete');
        if ($statement->company_id !== $this->company($request)->id) abort(403);
        $deleted = DB::transaction(function () use ($statement): bool {
            $lockedStatement = BankStatement::query()->lockForUpdate()->findOrFail($statement->id);
            if ($lockedStatement->status !== 'draft') return false;
            $lockedStatement->lines()->update(['matched_journal_item_id' => null, 'status' => 'unmatched']);
            $lockedStatement->delete();
            return true;
        });
        if (! $deleted) return back()->with('error', 'Un relevé rapproché ne peut pas être supprimé.');
        return back()->with('success', 'Relevé supprimé.');
    }

    public function storeLine(Request $request)
    {
        $this->authorizeModulePermission($request, 'can_create');
        $company = $this->company($request);
        $d = $request->validate(['bank_statement_id'=>['required', \Illuminate\Validation\Rule::exists('bank_statements','id')->where('company_id', $company->id)],'transaction_date'=>'required|date','reference'=>'nullable|string','description'=>'nullable|string','debit'=>'nullable|numeric|min:0','credit'=>'nullable|numeric|min:0']);
        if ((float) ($d['debit'] ?? 0) > 0 && (float) ($d['credit'] ?? 0) > 0) {
            return back()->withErrors(['debit' => 'Une ligne ne peut pas contenir un débit et un crédit simultanément.']);
        }
        $statement = BankStatement::query()->where('company_id', $company->id)->findOrFail($d['bank_statement_id']);
        if ($statement->status !== 'draft') return back()->with('error', 'Un relevé rapproché ne peut plus être modifié.');
        if ($d['transaction_date'] < $statement->period_start->toDateString()
            || $d['transaction_date'] > $statement->period_end->toDateString()) {
            return back()->withErrors(['transaction_date' => 'La date doit appartenir à la période du relevé.']);
        }
        try {
            DB::transaction(function () use ($d, $company): void {
            $lockedStatement = BankStatement::query()->where('company_id', $company->id)
                ->lockForUpdate()->findOrFail($d['bank_statement_id']);
            if ($lockedStatement->status !== 'draft') {
                throw new \RuntimeException('Un relevé rapproché ne peut plus être modifié.');
            }
            if ($d['transaction_date'] < $lockedStatement->period_start->toDateString()
                || $d['transaction_date'] > $lockedStatement->period_end->toDateString()) {
                throw new \RuntimeException('La date doit appartenir à la période du relevé.');
            }
            $lockedStatement->lines()->create([
                'transaction_date' => $d['transaction_date'],
                'reference' => $d['reference'] ?? null,
                'description' => $d['description'] ?? null,
                'debit' => $d['debit'] ?? 0,
                'credit' => $d['credit'] ?? 0,
                'status' => 'unmatched',
            ]);
            });
        } catch (\RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }
        return back()->with('success', 'Ligne ajoutée.');
    }

    public function matchLine(Request $request, BankStatementLine $line)
    {
        $this->authorizeModulePermission($request, 'can_edit');
        $company = $this->company($request);
        if ($line->statement->company_id !== $company->id) abort(403);
        $d = $request->validate(['journal_item_id'=>['required', \Illuminate\Validation\Rule::exists('journal_items','id')->where(function ($q) use ($company) {
            $q->whereIn('journal_entry_id', \App\Modules\Accounting\Models\JournalEntry::where('company_id', $company->id)->pluck('id'));
        })]]);
        try {
            DB::transaction(function () use ($line, $d, $company, $request): void {
            $statement = BankStatement::query()->where('company_id', $company->id)->lockForUpdate()->findOrFail($line->bank_statement_id);
            $lockedLine = BankStatementLine::query()->lockForUpdate()->findOrFail($line->id);
            if ($statement->status !== 'draft') {
                throw new \RuntimeException('Un relevé rapproché est verrouillé.');
            }
            if ($lockedLine->status === 'matched' || $lockedLine->matched_journal_item_id) {
                throw new \RuntimeException('Cette ligne est déjà rapprochée.');
            }

            $item = JournalItem::query()->with(['journalEntry', 'account'])->lockForUpdate()->findOrFail($d['journal_item_id']);
            if (! $item->journalEntry || $item->journalEntry->company_id !== $company->id || $item->journalEntry->status !== 'posted') {
                throw new \RuntimeException('Seule une ligne d’écriture comptabilisée de la même entreprise peut être rapprochée.');
            }
            if (! $item->account || ! str_starts_with((string) $item->account->number, '52')) {
                throw new \RuntimeException('La ligne comptable doit appartenir à un compte bancaire (52).');
            }
            if ($statement->account_id && (int) $item->account_id !== (int) $statement->account_id) {
                throw new \RuntimeException('Le compte de l’écriture ne correspond pas au compte du relevé.');
            }
            if (BankStatementLine::query()->where('matched_journal_item_id', $item->id)->exists()) {
                throw new \RuntimeException('Cette ligne comptable est déjà utilisée dans un autre rapprochement.');
            }

            $statementAmount = (float) $lockedLine->debit > 0
                ? (float) $lockedLine->debit
                : (float) $lockedLine->credit;
            $journalAmount = (float) $lockedLine->debit > 0
                ? (float) $item->credit
                : (float) $item->debit;
            if ($statementAmount <= 0 || abs($statementAmount - $journalAmount) >= 0.01) {
                throw new \RuntimeException('Le montant ou le sens débit/crédit ne correspond pas à la ligne du relevé.');
            }

            $lockedLine->update(['matched_journal_item_id' => $item->id, 'status' => 'matched']);
            activity()->performedOn($lockedLine)->causedBy($request->user())
                ->withProperties(['journal_item_id' => $item->id])
                ->log('Rapprochement bancaire confirmé');
            });
        } catch (\RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }
        return back()->with('success', 'Ligne rapprochée.');
    }

    public function unmatchLine(Request $request, BankStatementLine $line)
    {
        $this->authorizeModulePermission($request, 'can_edit');
        if ($line->statement->company_id !== $this->company($request)->id) abort(403);
        if ($line->statement->status !== 'draft') return back()->with('error', 'Un relevé rapproché est verrouillé.');
        try {
            DB::transaction(function () use ($line, $request): void {
            $statement = BankStatement::query()->lockForUpdate()->findOrFail($line->bank_statement_id);
            if ($statement->status !== 'draft') throw new \RuntimeException('Un relevé rapproché est verrouillé.');
            $lockedLine = BankStatementLine::query()->lockForUpdate()->findOrFail($line->id);
            $lockedLine->update(['matched_journal_item_id' => null, 'status' => 'unmatched']);
            activity()->performedOn($lockedLine)->causedBy($request->user())->log('Rapprochement bancaire annulé');
            });
        } catch (\RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }
        return back()->with('success', 'Rapprochement annulé.');
    }

    public function destroyLine(Request $request, BankStatementLine $line)
    {
        $this->authorizeModulePermission($request, 'can_delete');
        if ($line->statement->company_id !== $this->company($request)->id) abort(403);
        if ($line->statement->status !== 'draft') return back()->with('error', 'Un relevé rapproché est verrouillé.');
        try {
            DB::transaction(function () use ($line): void {
            $statement = BankStatement::query()->lockForUpdate()->findOrFail($line->bank_statement_id);
            if ($statement->status !== 'draft') throw new \RuntimeException('Un relevé rapproché est verrouillé.');
            BankStatementLine::query()->lockForUpdate()->findOrFail($line->id)->delete();
            });
        } catch (\RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }
        return back()->with('success', 'Ligne supprimée.');
    }

    public function reconcile(Request $request, BankStatement $statement)
    {
        $this->authorizeModulePermission($request, 'can_edit');
        if ($statement->company_id !== $this->company($request)->id) abort(403);
        $result = DB::transaction(function () use ($statement): array {
            $lockedStatement = BankStatement::query()->lockForUpdate()->findOrFail($statement->id);
            if ($lockedStatement->status !== 'draft') {
                return ['error' => 'Ce relevé est déjà rapproché.'];
            }
            $unmatched = $lockedStatement->lines()->where(function ($query): void {
                $query->where('status', '!=', 'matched')->orWhereNull('matched_journal_item_id');
            })->count();
            if ($unmatched > 0) {
                return ['error' => $unmatched . ' ligne(s) non rapprochée(s).'];
            }
            $calculatedClosing = round(
                (float) $lockedStatement->opening_balance
                    + (float) $lockedStatement->lines()->sum('credit')
                    - (float) $lockedStatement->lines()->sum('debit'),
                2
            );
            if (abs($calculatedClosing - (float) $lockedStatement->closing_balance) >= 0.01) {
                return ['error' => 'Clôture bloquée : le solde de clôture ne correspond pas au solde initial et aux mouvements du relevé.'];
            }
            $lockedStatement->update(['status' => 'reconciled']);
            return ['error' => null];
        });
        if ($result['error']) return back()->with('error', $result['error']);
        return back()->with('success', 'Relevé rapproché.');
    }

    private function authorizeModulePermission(Request $request, string $permission): void
    {
        abort_unless($request->user()->hasModulePermission('treasury', $permission), 403);
    }
}
