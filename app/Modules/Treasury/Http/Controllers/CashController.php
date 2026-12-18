<?php

namespace App\Modules\Treasury\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Treasury\Models\CashRegister;
use App\Modules\Treasury\Models\CashTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CashController extends Controller
{
    public function __construct()
    {
        $this->middleware('module:cash');
    }

    protected function company(Request $request): Company
    {
        return $this->currentCompany($request);
    }

    public function index(Request $request)
    {
        $company = $this->company($request);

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
                'expected_closing_balance' => $r->expected_closing_balance !== null ? (float) $r->expected_closing_balance : null,
                'reconciliation_difference' => $r->reconciliation_difference !== null ? (float) $r->reconciliation_difference : null,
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

        return Inertia::render('Cash/Index', [
            'cashRegisters' => $cashRegisters,
            'selectedCash' => $selectedCash,
            'cashTransactions' => $cashTransactions,
        ]);
    }

    public function storeRegister(Request $request)
    {
        $this->authorizeModulePermission($request, 'can_create');
        $data = $request->validate([
            'period_start' => 'required|date',
            'period_end' => 'required|date|after_or_equal:period_start',
            'opening_balance' => 'nullable|numeric',
            'closing_balance' => 'nullable|numeric',
        ]);

        CashRegister::create([
            'company_id' => $this->company($request)->id,
            'period_start' => $data['period_start'],
            'period_end' => $data['period_end'],
            'opening_balance' => $data['opening_balance'] ?? 0,
            'closing_balance' => $data['closing_balance'] ?? 0,
            'status' => 'draft',
        ]);

        return back()->with('success', 'Session de caisse créée.');
    }

    public function destroyRegister(Request $request, CashRegister $register)
    {
        if ($register->company_id !== $this->company($request)->id) abort(403);
        $this->authorizeModulePermission($request, 'can_delete');
        $closed = DB::transaction(function () use ($register): bool {
            $lockedRegister = CashRegister::query()->lockForUpdate()->findOrFail($register->id);
            if ($lockedRegister->status === 'closed') return true;
            $lockedRegister->transactions()->delete();
            $lockedRegister->delete();
            return false;
        });
        if ($closed) return back()->with('error', 'Une session clôturée ne peut pas être supprimée.');

        return back()->with('success', 'Session de caisse supprimée.');
    }

    public function closeRegister(Request $request, CashRegister $register)
    {
        if ($register->company_id !== $this->company($request)->id) abort(403);
        $this->authorizeModulePermission($request, 'can_edit');
        $data = $request->validate([
            'closing_balance' => ['required', 'numeric'],
        ]);

        $difference = DB::transaction(function () use ($register, $data, $request): float {
            $lockedRegister = CashRegister::query()->where('company_id', $register->company_id)
                ->lockForUpdate()->findOrFail($register->id);
            if ($lockedRegister->status === 'closed') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'closing_balance' => 'Cette session est déjà clôturée.',
                ]);
            }

            $transactionsIn = (float) $lockedRegister->transactions()->where('type', 'in')->sum('amount');
            $transactionsOut = (float) $lockedRegister->transactions()->where('type', 'out')->sum('amount');
            $expected = (float) $lockedRegister->opening_balance + $transactionsIn - $transactionsOut;
            $closing = (float) $data['closing_balance'];
            $difference = round($closing - $expected, 2);

            $lockedRegister->update([
                'closing_balance' => $closing,
                'expected_closing_balance' => $expected,
                'reconciliation_difference' => $difference,
                'closed_at' => $difference == 0.0 ? now() : null,
                'closed_by' => $difference == 0.0 ? $request->user()->id : null,
                'status' => $difference == 0.0 ? 'closed' : 'reconciliation_error',
            ]);

            return $difference;
        });

        if ($difference != 0.0) {
            return back()->withErrors([
                'closing_balance' => 'Clôture bloquée : écart de caisse de ' . number_format($difference, 0, ',', ' ') . ' FCFA.',
            ]);
        }

        return back()->with('success', 'Session de caisse clôturée et rapprochée.');
    }

    public function storeTransaction(Request $request)
    {
        $this->authorizeModulePermission($request, 'can_create');
        $company = $this->company($request);
        $data = $request->validate([
            'cash_register_id' => ['required', \Illuminate\Validation\Rule::exists('cash_registers', 'id')->where('company_id', $company->id)],
            'transaction_date' => 'required|date',
            'reference' => 'nullable|string',
            'description' => 'nullable|string',
            'type' => 'required|in:in,out',
            'amount' => 'required|numeric|min:0.01',
        ]);

        $register = CashRegister::query()->where('company_id', $company->id)->findOrFail($data['cash_register_id']);
        if ($register->status === 'closed') return back()->with('error', 'Impossible d’ajouter une transaction à une session clôturée.');
        if ($data['transaction_date'] < $register->period_start->toDateString()
            || $data['transaction_date'] > $register->period_end->toDateString()) {
            return back()->withErrors(['transaction_date' => 'La date doit appartenir à la période de caisse.']);
        }

        DB::transaction(function () use ($register, $data): void {
            $lockedRegister = CashRegister::query()->lockForUpdate()->findOrFail($register->id);
            if ($lockedRegister->status === 'closed') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'cash_register_id' => 'Impossible d’ajouter une transaction à une session clôturée.',
                ]);
            }
            CashTransaction::create([
                'cash_register_id' => $lockedRegister->id,
                'transaction_date' => $data['transaction_date'],
                'reference' => $data['reference'] ?? null,
                'description' => $data['description'] ?? null,
                'type' => $data['type'],
                'amount' => $data['amount'],
                'status' => 'recorded',
            ]);
        });

        return back()->with('success', 'Transaction de caisse enregistrée.');
    }

    public function destroyTransaction(Request $request, CashTransaction $transaction)
    {
        if ($transaction->register->company_id !== $this->company($request)->id) abort(403);
        $this->authorizeModulePermission($request, 'can_delete');
        if ($transaction->register->status === 'closed') return back()->with('error', 'Une transaction de session clôturée ne peut pas être supprimée.');
        DB::transaction(function () use ($transaction): void {
            $register = CashRegister::query()->lockForUpdate()->findOrFail($transaction->cash_register_id);
            if ($register->status === 'closed') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'transaction' => 'Une transaction de session clôturée ne peut pas être supprimée.',
                ]);
            }
            $transaction->delete();
        });

        return back()->with('success', 'Transaction supprimée.');
    }

    public function importTransactions(Request $request)
    {
        $this->authorizeModulePermission($request, 'can_create');
        $company = $this->company($request);
        $request->validate([
            'register_id' => ['required', Rule::exists('cash_registers', 'id')->where('company_id', $company->id)],
            'file' => 'required|file|mimes:csv,txt,json|max:5120',
        ]);

        $register = CashRegister::where('company_id', $company->id)
            ->findOrFail($request->input('register_id'));
        if ($register->status === 'closed') {
            return back()->with('error', 'Impossible d’importer des transactions dans une session clôturée.');
        }

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $result = DB::transaction(function () use ($register, $file, $extension): array {
            $lockedRegister = CashRegister::query()->lockForUpdate()->findOrFail($register->id);
            if ($lockedRegister->status === 'closed') {
                return ['closed' => true, 'created' => 0, 'errors' => 0];
            }
            $created = 0;
            $errors = 0;

            if ($extension === 'json') {
                $content = json_decode(file_get_contents($file->getRealPath()), true);
                if (!is_array($content)) {
                    return ['invalid_json' => true, 'created' => 0, 'errors' => 0];
                }
                foreach ($content as $row) {
                    if (!is_array($row) || !$this->createCashTransaction($lockedRegister, $row)) {
                        $errors++;
                        continue;
                    }
                    $created++;
                }
            } elseif (($handle = fopen($file->getRealPath(), 'r')) !== false) {
                fgetcsv($handle);
                while (($row = fgetcsv($handle)) !== false) {
                    if (!$row) { $errors++; continue; }
                    $payload = [
                        'transaction_date' => $row[0] ?? null,
                        'reference' => $row[1] ?? null,
                        'description' => $row[2] ?? null,
                        'type' => $row[3] ?? null,
                        'amount' => $row[4] ?? null,
                    ];
                    if (!$this->createCashTransaction($lockedRegister, $payload)) {
                        $errors++;
                        continue;
                    }
                    $created++;
                }
                fclose($handle);
            }

            return ['created' => $created, 'errors' => $errors];
        });

        if (($result['closed'] ?? false) === true) return back()->with('error', 'Impossible d’importer des transactions dans une session clôturée.');
        if (($result['invalid_json'] ?? false) === true) return back()->with('error', 'Le fichier JSON est invalide.');

        return back()->with('success', "{$result['created']} transaction(s) importée(s), {$result['errors']} erreur(s).");
    }

    public function exportTransactions(Request $request, string $format)
    {
        $company = $this->company($request);
        $registerId = $request->query('register_id');

        $query = CashTransaction::query()->whereIn('cash_register_id', CashRegister::where('company_id', $company->id)->pluck('id'));
        if ($registerId) {
            $query->where('cash_register_id', $registerId);
        }

        $transactions = $query->with('register')->orderBy('transaction_date')->get();

        $rows = $transactions->map(function (CashTransaction $transaction) {
            return [
                $transaction->register->period_start->toDateString(),
                $transaction->register->period_end->toDateString(),
                $transaction->transaction_date->toDateString(),
                $transaction->reference,
                $transaction->description,
                $transaction->type,
                number_format((float) $transaction->amount, 2, '.', ''),
            ];
        })->all();

        if ($format === 'csv') {
            return $this->csvResponse('caisse_' . now()->format('Ymd') . '.csv', [
                'Période début',
                'Période fin',
                'Date',
                'Référence',
                'Description',
                'Type',
                'Montant',
            ], $rows);
        }

        if ($format === 'json') {
            $payload = $transactions->map(fn (CashTransaction $transaction) => [
                'period_start' => $transaction->register->period_start->toDateString(),
                'period_end' => $transaction->register->period_end->toDateString(),
                'transaction_date' => $transaction->transaction_date->toDateString(),
                'reference' => $transaction->reference,
                'description' => $transaction->description,
                'type' => $transaction->type,
                'amount' => (float) $transaction->amount,
            ]);

            return response()->json($payload, 200, [
                'Content-Disposition' => 'attachment; filename="caisse_' . now()->format('Ymd') . '.json"',
                'Content-Type' => 'application/json',
            ]);
        }

        abort(404);
    }

    protected function createCashTransaction(CashRegister $register, array $row): bool
    {
        if ($register->status === 'closed') {
            return false;
        }
        $date = trim((string) ($row['transaction_date'] ?? ''));
        $type = Str::lower(trim((string) ($row['type'] ?? '')));
        $amount = isset($row['amount']) ? (float) $row['amount'] : 0;

        if (!$date || $amount <= 0) {
            return false;
        }

        if (in_array($type, ['entrée', 'entree', 'debit'], true)) {
            $type = 'in';
        }

        if (in_array($type, ['sortie', 'credit'], true)) {
            $type = 'out';
        }

        if (!in_array($type, ['in', 'out'], true)) {
            return false;
        }

        $timestamp = strtotime($date);
        if ($timestamp === false) {
            return false;
        }

        $transactionDate = date('Y-m-d', $timestamp);
        if ($transactionDate < $register->period_start->toDateString()
            || $transactionDate > $register->period_end->toDateString()) {
            return false;
        }

        CashTransaction::create([
            'cash_register_id' => $register->id,
            'transaction_date' => $transactionDate,
            'reference' => $row['reference'] ?? null,
            'description' => $row['description'] ?? null,
            'type' => $type,
            'amount' => $amount,
            'status' => 'recorded',
        ]);

        return true;
    }

    protected function csvResponse(string $filename, array $header, array $rows)
    {
        $callback = function () use ($header, $rows) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $header, ';');
            foreach ($rows as $row) {
                fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], $row), ';');
            }
            fclose($handle);
        };

        return response()->stream($callback, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Neutralise l'injection de formule CSV : si une cellule commence par
     * =, +, -, ou @, un tableur (Excel, LibreOffice...) peut l'interpréter
     * comme une formule. On préfixe d'une apostrophe pour forcer le texte.
     */
    protected function sanitizeCsvCell($value)
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'" . $value;
        }

        return $value;
    }

    private function authorizeModulePermission(Request $request, string $permission): void
    {
        abort_unless($request->user()->hasModulePermission('cash', $permission), 403);
    }
}
