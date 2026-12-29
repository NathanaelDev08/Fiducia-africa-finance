<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Hr\Models\Employee;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\Payslip;
use App\Modules\Payroll\Models\PayrollVariable;
use App\Modules\Payroll\Models\PayrollPayment;
use App\Modules\Payroll\Models\SocialContribution;
use App\Modules\Payroll\Services\PayrollAccountingService;
use App\Modules\Payroll\Services\PayrollPreflightService;
use App\Modules\Payroll\Services\PayrollEngine;
use App\Modules\Payroll\Services\PayslipPdfData;
use App\Modules\Accounting\Models\JournalEntry;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PayrollController extends Controller
{
    public function __construct()
    {
        $this->middleware('module:payroll');
    }

    protected function company(Request $request): Company
    {
        return $this->currentCompany($request);
    }

    /* ===== ONGLET 1 : PÉRIODES (liste globale) ===== */
    public function index(Request $request)
    {
        $company = $this->company($request);

        $payRuns = PayRun::where('company_id', $company->id)
            ->with('accountingEntry:id,reference')
            ->withCount('payslips')
            ->withSum('payslips', 'net_salary')
            ->withSum('payslips', 'gross_salary')
            ->orderByDesc('period_start')->get()
            ->map(fn ($pr) => [
                'id' => $pr->id, 'name' => $pr->name, 'reference' => $pr->reference,
                'period_start' => $pr->period_start?->toDateString(),
                'period_end' => $pr->period_end?->toDateString(),
                'status' => $pr->status, 'is_locked' => (bool) $pr->is_locked,
                'payslips_count' => $pr->payslips_count,
                'total_net' => (float) ($pr->payslips_sum_net_salary ?? 0),
                'total_gross' => (float) ($pr->payslips_sum_gross_salary ?? 0),
                'accounting_entry' => $pr->accountingEntry ? [
                    'id' => $pr->accountingEntry->id,
                    'reference' => $pr->accountingEntry->reference,
                ] : null,
            ]);

        return Inertia::render('Payroll/Index', [
            'activeTab' => 'periodes',
            'payRuns' => $payRuns,
            'stats' => [
                'total_runs' => $payRuns->count(),
                'total_employees_active' => Employee::where('company_id', $company->id)->where('status', 'active')->count(),
            ],
        ]);
    }

    public function bulletins(Request $request)
    {
        $company = $this->company($request);
        $payslips = Payslip::where('company_id', $company->id)
            ->with(['employee', 'payRun'])->orderByDesc('id')->limit(200)->get()
            ->map(fn ($ps) => [
                'id' => $ps->id,
                'employee' => [
                    'full_name' => trim(($ps->employee->first_name ?? '') . ' ' . ($ps->employee->last_name ?? '')),
                    'matricule' => $ps->employee->matricule ?? '',
                ],
                'pay_run' => ['name' => $ps->payRun->name ?? ''],
                'gross_salary' => (float) $ps->gross_salary,
                'total_deductions' => (float) $ps->total_deductions,
                'net_salary' => (float) $ps->net_salary,
            ]);
        return Inertia::render('Payroll/Index', ['activeTab' => 'bulletins', 'payslips' => $payslips]);
    }

    public function calculs(Request $request)
    {
        $company = $this->company($request);
        $today = now()->toDateString();
        $payItems = PayItem::where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', $company->id))
            ->with('rates')->orderBy('display_order')->get()
            ->map(function ($item) use ($today) {
                $rate = $item->rates->first(fn ($r) => $r->effective_from <= $today && (!$r->effective_until || $r->effective_until >= $today) && $r->is_active);
                return [
                    'code' => $item->code, 'name' => $item->name, 'type' => $item->type,
                    'rate' => $rate && $rate->rate !== null ? (float) $rate->rate : null,
                    'fixed_amount' => $rate && $rate->fixed_amount !== null ? (float) $rate->fixed_amount : null,
                    'ceiling' => $rate && $rate->ceiling !== null ? (float) $rate->ceiling : null,
                ];
            });
        $contributions = SocialContribution::with('rates')->where('is_active', true)->get()
            ->map(function ($c) use ($today) {
                $rate = $c->rates->first(fn ($r) => $r->effective_from <= $today && (!$r->effective_until || $r->effective_until >= $today) && $r->is_active);
                return [
                    'code' => $c->code, 'name' => $c->name, 'organism' => $c->organism,
                    'employee_rate' => $rate ? (float) $rate->employee_rate : 0,
                    'employer_rate' => $rate ? (float) $rate->employer_rate : 0,
                    'ceiling' => $rate && $rate->ceiling !== null ? (float) $rate->ceiling : null,
                ];
            });
        return Inertia::render('Payroll/Index', ['activeTab' => 'calculs', 'payItems' => $payItems, 'contributions' => $contributions]);
    }

    public function integration(Request $request)
    {
        $company = $this->company($request);
        $payRuns = PayRun::where('company_id', $company->id)
            ->with('accountingEntry')
            ->withSum('payslips', 'net_salary')
            ->withSum('payslips', 'employer_contributions')
            ->orderByDesc('period_start')->get()
            ->map(fn ($pr) => [
                'id' => $pr->id, 'name' => $pr->name, 'reference' => $pr->reference,
                'status' => $pr->status,
                'total_net' => (float) ($pr->payslips_sum_net_salary ?? 0),
                'total_employer' => (float) ($pr->payslips_sum_employer_contributions ?? 0),
                'accounting_entry' => $pr->accountingEntry ? ['id' => $pr->accountingEntry->id, 'reference' => $pr->accountingEntry->reference] : null,
            ]);
        return Inertia::render('Payroll/Index', ['activeTab' => 'integration', 'payRuns' => $payRuns]);
    }

    public function create(Request $request)
    {
        return Inertia::render('Payroll/CreatePeriode', [
            'activeTab' => 'periodes',
        ]);
    }

    /* ===== PAGE DÉTAIL D'UNE PÉRIODE (avec onglets) ===== */
    public function show(Request $request, PayRun $payRun)
    {
        $company = $this->company($request);
        if ($payRun->company_id !== $company->id) abort(403);

        $payRun->load('payslips.employee.department', 'payslips.items.payItem');
        $employees = Employee::query()
            ->where('company_id', $company->id)
            ->where('status', 'active')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'matricule']);
        $payItems = PayItem::query()
            ->where(fn ($query) => $query->whereNull('company_id')->orWhere('company_id', $company->id))
            ->where('is_active', true)
            ->whereIn('type', ['earning', 'deduction'])
            ->orderByRaw('company_id IS NULL')
            ->orderBy('display_order')
            ->get(['id', 'code', 'name', 'type'])
            ->unique('code')
            ->values();
        $payrollVariables = PayrollVariable::query()
            ->where('company_id', $company->id)
            ->where('pay_run_id', $payRun->id)
            ->with(['employee', 'payItem'])
            ->orderBy('effective_date')
            ->orderBy('id')
            ->get()
            ->map(fn ($variable) => [
                'id' => $variable->id,
                'employee' => trim(($variable->employee->first_name ?? '') . ' ' . ($variable->employee->last_name ?? '')),
                'pay_item' => $variable->payItem->name ?? 'Rubrique supprimée',
                'pay_item_code' => $variable->payItem->code ?? '',
                'amount' => (float) $variable->amount,
                'quantity' => $variable->quantity !== null ? (float) $variable->quantity : null,
                'effective_date' => $variable->effective_date?->toDateString(),
                'description' => $variable->description,
            ]);

        // Charger l'écriture comptable avec ses lignes (si existe)
        $accountingEntry = null;
        if ($payRun->accounting_entry_id) {
            $entry = JournalEntry::with(['items.account', 'journal'])->find($payRun->accounting_entry_id);
            if ($entry) {
                $accountingEntry = [
                    'id' => $entry->id,
                    'reference' => $entry->reference,
                    'entry_date' => $entry->entry_date->toDateString(),
                    'description' => $entry->description,
                    'journal_code' => $entry->journal->code ?? null,
                    'journal_name' => $entry->journal->name ?? '—',
                    'total_debit' => (float) $entry->total_debit,
                    'total_credit' => (float) $entry->total_credit,
                    'items' => $entry->items->map(fn ($item) => [
                        'account_number' => $item->account->number ?? '—',
                        'account_name' => $item->account->name ?? '—',
                        'description' => $item->description,
                        'debit' => (float) $item->debit,
                        'credit' => (float) $item->credit,
                    ]),
                ];
            }
        }

        // Historique d'audit (Spatie Activity Log)
        $history = \Spatie\Activitylog\Models\Activity::where('subject_type', PayRun::class)
            ->where('subject_id', $payRun->id)
            ->with('causer')
            ->orderByDesc('created_at')->limit(50)->get()
            ->map(fn ($a) => [
                'description' => $a->description,
                'user' => $a->causer ? ($a->causer->name ?? 'Système') : 'Système',
                'created_at' => $a->created_at->format('d/m/Y H:i'),
                'properties' => $a->properties ? json_encode($a->properties) : null,
            ]);

        $statutoryLines = $payRun->payslips
            ->flatMap(fn ($payslip) => $payslip->items)
            ->filter(fn ($item) => in_array($item->type, ['employee_contribution', 'employer_contribution', 'tax', 'tax_credit'], true))
            ->groupBy(fn ($item) => $item->type . ':' . ($item->pay_item_id ?? $item->name))
            ->map(fn ($items) => [
                'label' => $items->first()->name,
                'type' => $items->first()->type,
                'amount' => (float) $items->sum('amount'),
            ])
            ->values();
        $departmentSummary = $payRun->payslips
            ->groupBy(fn ($payslip) => $payslip->employee->department->name ?? 'Sans service')
            ->map(fn ($payslips, $department) => [
                'department' => $department,
                'employees' => $payslips->count(),
                'gross' => (float) $payslips->sum('gross_salary'),
                'deductions' => (float) $payslips->sum('total_deductions'),
                'net' => (float) $payslips->sum('net_salary'),
                'employer' => (float) $payslips->sum('employer_contributions'),
            ])
            ->values();
        $snapshot = $payRun->payroll_rules_snapshot;
        $activeRules = $snapshot['rules'] ?? app(\App\Modules\Payroll\Services\PayrollRulesService::class)->forCompany($company);
        $grossTotal = (float) $payRun->payslips->sum('gross_salary');
        $deductionsTotal = (float) $payRun->payslips->sum('total_deductions');
        $netTotal = (float) $payRun->payslips->sum('net_salary');
        $liabilityTotals = $this->liabilityTotals($payRun);
        $paymentsByCode = PayrollPayment::query()
            ->where('company_id', $company->id)
            ->where('pay_run_id', $payRun->id)
            ->selectRaw('liability_code, SUM(amount) as paid_amount')
            ->groupBy('liability_code')
            ->pluck('paid_amount', 'liability_code');
        $liabilityLabels = [
            'NET_SALARIES' => 'Salaires nets',
            'CNPS' => 'CNPS (parts salariale et patronale)',
            'CMU' => 'CMU (parts salariale et patronale)',
            'ITS' => 'Impôt sur les traitements et salaires',
            'FDFP' => 'Contributions FDFP',
            'EMPLOYER_CONTRIBUTION' => 'Contribution employeur',
            'ADVANCE_RECOVERY' => 'Récupération des avances et prêts',
            'INSURANCE' => 'Assurance et mutuelle',
            'OTHER_DEDUCTIONS' => 'Autres retenues salariales',
        ];
        $paymentReconciliation = collect($liabilityLabels)
            ->map(function ($label, $code) use ($liabilityTotals, $paymentsByCode) {
                $due = (float) ($liabilityTotals[$code] ?? 0);
                $paid = (float) ($paymentsByCode[$code] ?? 0);
                return [
                    'code' => $code,
                    'label' => $label,
                    'due' => $due,
                    'paid' => $paid,
                    'remaining' => max(0, round($due - $paid, 2)),
                    'status' => $due <= 0 || $paid >= $due - 0.01 ? 'paid' : ($paid > 0 ? 'partial' : 'due'),
                ];
            })
            ->filter(fn ($row) => $row['due'] > 0)
            ->values();
        $paymentRecords = PayrollPayment::query()
            ->where('company_id', $company->id)
            ->where('pay_run_id', $payRun->id)
            ->with(['createdBy', 'journalEntry'])
            ->orderByDesc('paid_on')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($payment) => [
                'id' => $payment->id,
                'liability_code' => $payment->liability_code,
                'amount' => (float) $payment->amount,
                'paid_on' => $payment->paid_on?->toDateString(),
                'reference' => $payment->payment_reference,
                'payment_method' => $payment->payment_method,
                'journal_entry_id' => $payment->journal_entry_id,
                'journal_reference' => $payment->journalEntry->reference ?? null,
                'created_by' => $payment->createdBy->name ?? 'Système',
            ]);
        $preflight = app(PayrollPreflightService::class)->inspect($payRun);

        return Inertia::render('Payroll/Show', [
            'payRun' => [
                'id' => $payRun->id, 'name' => $payRun->name, 'reference' => $payRun->reference,
                'period_start' => $payRun->period_start?->toDateString(),
                'period_end' => $payRun->period_end?->toDateString(),
                'payment_date' => $payRun->payment_date?->toDateString(),
                'status' => $payRun->status, 'is_locked' => (bool) $payRun->is_locked,
                'accounting_entry_id' => $payRun->accounting_entry_id,
                'payslips' => $payRun->payslips->map(fn ($ps) => [
                    'id' => $ps->id,
                    'employee' => [
                        'id' => $ps->employee->id,
                        'full_name' => trim(($ps->employee->first_name ?? '') . ' ' . ($ps->employee->last_name ?? '')),
                        'matricule' => $ps->employee->matricule ?? '',
                        'department' => $ps->employee->department->name ?? '—',
                    ],
                    'base_salary' => (float) $ps->base_salary,
                    'gross_salary' => (float) $ps->gross_salary,
                    'total_deductions' => (float) $ps->total_deductions,
                    'net_salary' => (float) $ps->net_salary,
                    'employer_contributions' => (float) $ps->employer_contributions,
                ]),
                'totals' => [
                    'gross' => (float) $payRun->payslips->sum('gross_salary'),
                    'net' => (float) $payRun->payslips->sum('net_salary'),
                    'deductions' => (float) $payRun->payslips->sum('total_deductions'),
                    'employer' => (float) $payRun->payslips->sum('employer_contributions'),
                ],
                'accounting_entry' => $accountingEntry,
                'history' => $history,
            ],
            'initialTab' => $request->query('tab', 'overview'),
            'employees' => $employees->map(fn ($employee) => [
                'id' => $employee->id,
                'name' => trim($employee->first_name . ' ' . $employee->last_name),
                'matricule' => $employee->matricule,
            ]),
            'payItems' => $payItems,
            'payrollVariables' => $payrollVariables,
            'preflight' => $preflight,
            'permissions' => [
                'validate' => $request->user()->can('validate', $payRun),
                'post' => $request->user()->can('post', $payRun),
            ],
            'payrollReport' => [
                'statutoryLines' => $statutoryLines,
                'departments' => $departmentSummary,
                'reconciliation' => [
                    'gross' => $grossTotal,
                    'deductions' => $deductionsTotal,
                    'net' => $netTotal,
                    'difference' => round($grossTotal - $deductionsTotal - $netTotal, 2),
                    'employer_cost' => $grossTotal + (float) $payRun->payslips->sum('employer_contributions'),
                ],
                'paymentReconciliation' => $paymentReconciliation,
                'payments' => $paymentRecords,
                'rules' => [
                    'source' => $snapshot['source'] ?? $activeRules['source'],
                    'provisional' => (bool) ($snapshot['provisional'] ?? $activeRules['provisional']),
                    'calculated_at' => $snapshot['calculated_at'] ?? null,
                    'warnings' => $activeRules['warnings'] ?? [],
                ],
            ],
        ]);
    }

    /* ===== ACTIONS ===== */
    public function store(Request $request)
    {
        $this->authorize('create', PayRun::class);
        $company = $this->company($request);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'reference' => 'required|string|max:50',
            'period_start' => 'required|date',
            'period_end' => 'required|date|after_or_equal:period_start',
            'payment_date' => 'nullable|date',
        ]);
        if (PayRun::where('company_id', $company->id)->where('period_start', $data['period_start'])->exists()) {
            return back()->withErrors(['period_start' => 'Une période existe déjà pour ces dates.']);
        }
        $payRun = PayRun::create(array_merge($data, ['company_id' => $company->id, 'status' => 'draft']));
        activity()->performedOn($payRun)->causedBy(auth()->user())->log('Création période de paie');
        return redirect()->route('payroll.show', $payRun->id)->with('success', 'Période créée. Lancez le calcul !');
    }

    public function calculate(Request $request, PayRun $payRun)
    {
        $this->authorize('calculate', $payRun);
        if ($payRun->is_locked) abort(403);
        try { app(PayrollEngine::class)->calculatePayRun($payRun); return back()->with('success', 'Calcul terminé !'); }
        catch (\Exception $e) { return back()->with('error', $e->getMessage()); }
    }

    public function storeVariable(Request $request, PayRun $payRun)
    {
        $this->authorize('create', PayRun::class);
        $company = $this->company($request);
        if ($payRun->company_id !== $company->id) abort(403);

        $data = $request->validate([
            'employee_id' => 'required|integer',
            'pay_item_id' => 'required|integer',
            'amount' => 'nullable|numeric|min:0',
            'quantity' => 'nullable|numeric|min:0',
            'effective_date' => 'required|date|after_or_equal:' . $payRun->period_start->toDateString() . '|before_or_equal:' . $payRun->period_end->toDateString(),
            'description' => 'nullable|string|max:1000',
        ]);

        return \Illuminate\Support\Facades\DB::transaction(function () use ($company, $payRun, $data) {
            $lockedRun = PayRun::query()->lockForUpdate()->findOrFail($payRun->id);
            if ($lockedRun->company_id !== $company->id) abort(403);
            if ($lockedRun->is_locked || $lockedRun->status !== 'draft') {
                return back()->with('error', 'Les variables ne peuvent être modifiées que sur une période en brouillon.');
            }

            $employee = Employee::query()
                ->where('company_id', $company->id)
                ->where('status', 'active')
                ->find($data['employee_id']);
            if (! $employee) {
                return back()->withErrors(['employee_id' => 'Sélectionnez un employé actif de cette entreprise.']);
            }

            $payItem = PayItem::query()
                ->where(fn ($query) => $query->whereNull('company_id')->orWhere('company_id', $company->id))
                ->where('is_active', true)
                ->whereIn('type', ['earning', 'deduction'])
                ->find($data['pay_item_id']);
            if (! $payItem) {
                return back()->withErrors(['pay_item_id' => 'Sélectionnez une rubrique active de cette entreprise.']);
            }

            $amount = $data['amount'] ?? null;
            $quantity = $data['quantity'] ?? null;
            if ($amount === null && $quantity === null) {
                return back()->withErrors(['amount' => 'Saisissez un montant ou une quantité.']);
            }

            $code = strtoupper(str_replace('-', '_', $payItem->code));
            if (
                preg_match('/^(?:HEURES_SUP|HS)_?T?[1-4]$/', $code)
                || in_array($code, ['ABSENCE_JOURS', 'RETARD_HEURES'], true)
            ) {
                if ($quantity === null) {
                    return back()->withErrors(['quantity' => 'Saisissez la quantité correspondant à cette rubrique.']);
                }
            }

            PayrollVariable::create([
                'company_id' => $company->id,
                'employee_id' => $employee->id,
                'pay_run_id' => $lockedRun->id,
                'pay_item_id' => $payItem->id,
                'amount' => $amount ?? 0,
                'quantity' => $quantity,
                'effective_date' => $data['effective_date'],
                'description' => $data['description'] ?? null,
            ]);

            activity()->performedOn($lockedRun)->causedBy(auth()->user())->log('Ajout d’une variable de paie');

            return back()->with('success', 'Variable de paie ajoutée.');
        });
    }

    public function destroyVariable(Request $request, PayRun $payRun, PayrollVariable $variable)
    {
        $this->authorize('create', PayRun::class);
        $company = $this->company($request);
        if ($payRun->company_id !== $company->id) abort(403);
        return \Illuminate\Support\Facades\DB::transaction(function () use ($company, $payRun, $variable) {
            $lockedRun = PayRun::query()->lockForUpdate()->findOrFail($payRun->id);
            if ($lockedRun->company_id !== $company->id) abort(403);
            if ($lockedRun->is_locked || $lockedRun->status !== 'draft') {
                return back()->with('error', 'Les variables ne peuvent être modifiées que sur une période en brouillon.');
            }
            if ($variable->company_id !== $company->id || $variable->pay_run_id !== $lockedRun->id) abort(404);

            $variable->delete();
            activity()->performedOn($lockedRun)->causedBy(auth()->user())->log('Suppression d’une variable de paie');

            return back()->with('success', 'Variable de paie supprimée.');
        });
    }

    public function storePayment(Request $request, PayRun $payRun)
    {
        $this->authorize('post', $payRun);
        $company = $this->company($request);
        if ($payRun->company_id !== $company->id) abort(403);

        $data = $request->validate([
            'liability_code' => 'required|in:NET_SALARIES,CNPS,CMU,ITS,FDFP,EMPLOYER_CONTRIBUTION,ADVANCE_RECOVERY,INSURANCE,OTHER_DEDUCTIONS',
            'payment_method' => 'required|in:bank,cash',
            'amount' => 'required|numeric|min:0.01',
            'paid_on' => 'required|date',
            'payment_reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
        ]);

        return \Illuminate\Support\Facades\DB::transaction(function () use ($company, $payRun, $data) {
            $lockedRun = PayRun::query()->lockForUpdate()->findOrFail($payRun->id);
            if ($lockedRun->company_id !== $company->id) abort(403);
            if (in_array($lockedRun->status, ['draft', 'calculated', 'validated'], true)) {
                return back()->with('error', 'Comptabilisez la période avant d’enregistrer un paiement.');
            }

            $due = (float) ($this->liabilityTotals($lockedRun)[$data['liability_code']] ?? 0);
            $paid = (float) PayrollPayment::query()
                ->where('company_id', $company->id)
                ->where('pay_run_id', $lockedRun->id)
                ->where('liability_code', $data['liability_code'])
                ->sum('amount');
            $remaining = round($due - $paid, 2);

            if ($due <= 0 || (float) $data['amount'] > $remaining + 0.001) {
                return back()->withErrors([
                    'amount' => $due <= 0
                        ? 'Aucun montant n’est dû pour cette catégorie.'
                        : "Le paiement dépasse le solde restant de {$remaining} FCFA.",
                ]);
            }

            $payment = PayrollPayment::create([
                'company_id' => $company->id,
                'pay_run_id' => $lockedRun->id,
                'created_by' => auth()->id(),
                'liability_code' => $data['liability_code'],
                'payment_method' => $data['payment_method'],
                'amount' => $data['amount'],
                'paid_on' => $data['paid_on'],
                'payment_reference' => $data['payment_reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
            app(PayrollAccountingService::class)->postPaymentToAccounting($payment);
            activity()->performedOn($lockedRun)->causedBy(auth()->user())->log('Enregistrement d’un paiement de paie');

            return back()->with('success', 'Paiement de paie enregistré.');
        });
    }

    private function liabilityTotals(PayRun $payRun): array
    {
        $payRun->loadMissing('payslips.items.payItem');
        $items = $payRun->payslips->flatMap(fn ($payslip) => $payslip->items);

        return [
            'NET_SALARIES' => (float) $payRun->payslips->sum('net_salary'),
            'CNPS' => (float) $items
                ->filter(fn ($item) => in_array($item->type, ['employee_contribution', 'employer_contribution'], true)
                    && str_starts_with(strtoupper($item->payItem?->code ?? ''), 'CNPS_'))
                ->sum('amount'),
            'CMU' => (float) $items
                ->filter(fn ($item) => in_array($item->type, ['employee_contribution', 'employer_contribution'], true)
                    && str_starts_with(strtoupper($item->payItem?->code ?? ''), 'CMU_'))
                ->sum('amount'),
            'ITS' => (float) $items->where('type', 'tax')->sum('amount'),
            'FDFP' => (float) $items
                ->filter(fn ($item) => $item->type === 'employer_contribution'
                    && str_starts_with(strtoupper($item->payItem?->code ?? ''), 'FDFP_'))
                ->sum('amount'),
            'EMPLOYER_CONTRIBUTION' => (float) $items
                ->filter(fn ($item) => $item->type === 'employer_contribution'
                    && strtoupper($item->payItem?->code ?? '') === 'CONTRIBUTION_EMPLOYEUR')
                ->sum('amount'),
            'ADVANCE_RECOVERY' => (float) $items
                ->filter(fn ($item) => $item->type === 'deduction'
                    && preg_match('/AVANCE|PRET/', strtoupper($item->payItem?->code ?? '')))
                ->sum('amount'),
            'INSURANCE' => (float) $items
                ->filter(fn ($item) => $item->type === 'deduction'
                    && preg_match('/ASSURANCE|MUTUELLE/', strtoupper($item->payItem?->code ?? '')))
                ->sum('amount'),
            'OTHER_DEDUCTIONS' => (float) $items
                ->filter(fn ($item) => $item->type === 'deduction'
                    && ! preg_match('/AVANCE|PRET|ASSURANCE|MUTUELLE/', strtoupper($item->payItem?->code ?? '')))
                ->sum('amount'),
        ];
    }

    public function validateRun(Request $request, PayRun $payRun)
    {
        $this->authorize('validate', $payRun);
        if ($payRun->is_locked) abort(403);
        if ($payRun->status !== 'calculated') return back()->with('error', 'La paie doit être calculée avant validation.');
        $preflight = app(PayrollPreflightService::class)->inspect($payRun);
        if (! $preflight['can_validate']) {
            return back()->with('error', collect($preflight['issues'])->pluck('message')->implode(' '));
        }
        $warnings = collect($preflight['issues'])->where('severity', 'warning')->values();
        if ($warnings->isNotEmpty() && ! $request->boolean('confirm_anomalies')) {
            return back()->with('error', 'Confirmez explicitement la validation des anomalies affichées.');
        }

        $payRun->update(['status' => 'validated', 'approved_by' => auth()->id(), 'approved_at' => now()]);
        activity()->performedOn($payRun)->causedBy(auth()->user())
            ->withProperties(['preflight_issues' => $preflight['issues']])
            ->log('Validation période de paie');
        return back()->with('success', 'Période validée.');
    }

    public function postToAccounting(Request $request, PayRun $payRun)
    {
        $this->authorize('post', $payRun);
        try {
            $entry = app(PayrollAccountingService::class)->postPayRunToAccounting($payRun);
            activity()->performedOn($payRun)->causedBy($request->user())
                ->withProperties(['accounting_entry_id' => $entry->id, 'accounting_reference' => $entry->reference])
                ->log('Comptabilisation période de paie');
            return back()->with('success', 'Écriture comptable générée !');
        }
        catch (\Exception $e) { return back()->with('error', $e->getMessage()); }
    }

    public function lock(Request $request, PayRun $payRun)
    {
        $this->authorize('lock', $payRun);
        if ($payRun->company_id !== $this->company($request)->id) abort(403);
        if (!$payRun->accounting_entry_id) return back()->with('error', 'La paie doit être comptabilisée avant verrouillage.');
        $payRun->update(['status' => 'locked', 'is_locked' => true, 'locked_by' => auth()->id(), 'locked_at' => now()]);
        activity()->performedOn($payRun)->causedBy(auth()->user())->log('Verrouillage période de paie');
        return back()->with('success', 'Période verrouillée.');
    }

    public function payslipPdf(Payslip $payslip)
    {
        $this->authorize('viewPayslip', $payslip);
        $company = $this->company(request());
        if ($payslip->company_id !== $company->id) abort(403);

        $pdf = Pdf::loadView('payroll.payslip-pdf', app(PayslipPdfData::class)->build($payslip));
        $pdf->setPaper('a4', 'portrait');

        $filename = 'bulletin_' . ($payslip->employee->matricule ?? $payslip->id) . '_' . now()->format('YmdHis') . '.pdf';

        return $pdf->download($filename);
    }

    /** Aperçu du bulletin dans le navigateur (sans téléchargement) */
    public function payslipView(\App\Modules\Payroll\Models\Payslip $payslip)
    {
        $this->authorize('viewPayslip', $payslip);
        $company = $this->company(request());
        if ($payslip->company_id !== $company->id) abort(403);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView(
            'payroll.payslip-pdf',
            app(PayslipPdfData::class)->build($payslip),
        );
        $pdf->setPaper('a4', 'portrait');

        $filename = 'bulletin_' . ($payslip->slip_number ?? $payslip->id) . '_' . now()->format('YmdHis') . '.pdf';

        return response($pdf->output(), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="' . $filename . '"')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    /** Suppression d'un bulletin */
    public function payslipDestroy(\App\Modules\Payroll\Models\Payslip $payslip)
    {
        $this->authorize('deletePayslip', $payslip);
        $company = $this->company(request());
        if ($payslip->company_id !== $company->id) abort(403);

        \Illuminate\Support\Facades\DB::table('payslip_items')->where('payslip_id', $payslip->id)->delete();
        $payslip->delete();

        return back()->with('success', 'Bulletin supprimé.');
    }
}
