<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalItem;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\Leave;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayrollVariable;
use App\Modules\Payroll\Models\Payslip;
use App\Modules\Payroll\Services\CiStatutoryReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HrPayrollSuiteController extends Controller
{
    public function __construct(
        private readonly CiStatutoryReportService $statutory,
    ) {}

    /**
     * Portail Employé en libre-service (/mon-espace).
     */
    public function employeePortal(Request $request)
    {
        $company = $this->currentCompany($request);
        $user = $request->user();

        $employee = Employee::query()
            ->where('company_id', $company->id)
            ->where(function ($q) use ($user): void {
                $q->where('user_id', $user->id)
                    ->orWhere('email', $user->email);
            })
            ->with(['department', 'position'])
            ->first();

        $payslips = $employee
            ? Payslip::query()
                ->where('company_id', $company->id)
                ->where('employee_id', $employee->id)
                ->with('payRun:id,name,period_start,period_end')
                ->orderByDesc('period_start')
                ->limit(24)
                ->get()
                ->map(fn (Payslip $ps) => [
                    'id' => $ps->id,
                    'period' => $ps->payRun?->name ?? $ps->period_start?->format('Y-m'),
                    'gross_salary' => (float) $ps->gross_salary,
                    'net_salary' => (float) $ps->net_salary,
                    'status' => $ps->status,
                ])
            : collect();

        $leaves = $employee
            ? Leave::query()
                ->where('company_id', $company->id)
                ->where('employee_id', $employee->id)
                ->orderByDesc('start_date')
                ->limit(20)
                ->get()
                ->map(fn (Leave $l) => [
                    'id' => $l->id,
                    'leave_type' => $l->leave_type,
                    'start_date' => $l->start_date?->toDateString(),
                    'end_date' => $l->end_date?->toDateString(),
                    'days_count' => (float) $l->days_count,
                    'status' => $l->status,
                    'reason' => $l->reason,
                ])
            : collect();

        $usedLeaveDays = (float) $leaves->where('status', 'approved')->sum('days_count');
        $annualEntitlement = 26.4; // Base CI : 2,2 jours / mois

        return Inertia::render('Hr/EmployeePortal', [
            'employee' => $employee ? [
                'id' => $employee->id,
                'matricule' => $employee->matricule,
                'full_name' => $employee->full_name,
                'department' => $employee->department?->name,
                'position' => $employee->position?->name,
                'hire_date' => $employee->hire_date?->toDateString(),
            ] : null,
            'leaveBalance' => [
                'entitled' => $annualEntitlement,
                'used' => $usedLeaveDays,
                'remaining' => max(0, round($annualEntitlement - $usedLeaveDays, 1)),
            ],
            'payslips' => $payslips,
            'leaves' => $leaves,
        ]);
    }

    public function storePortalLeave(Request $request)
    {
        $company = $this->currentCompany($request);
        $user = $request->user();
        $employee = Employee::query()
            ->where('company_id', $company->id)
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('email', $user->email))
            ->first();
        abort_unless($employee, 403, 'Aucun dossier employé rattaché à votre compte.');

        $data = $request->validate([
            'leave_type' => ['required', 'in:annual,sick,maternity,unpaid'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $days = Carbon::parse($data['start_date'])->diffInDays(Carbon::parse($data['end_date'])) + 1;

        Leave::create([
            'company_id' => $company->id,
            'employee_id' => $employee->id,
            'leave_type' => $data['leave_type'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'days_count' => $days,
            'reason' => $data['reason'] ?? null,
            'status' => 'pending',
        ]);

        return back()->with('success', 'Demande de congé envoyée pour validation.');
    }

    /**
     * Hub RH & Paie CI/UEMOA : Pointage/HS, Prêts/Acomptes, STC, DISA/FDFP/301.
     */
    public function index(Request $request)
    {
        $company = $this->currentCompany($request);
        abort_unless(
            $this->canAccessCompanyModule($request, $company, 'payroll', 'can_view')
            || $this->canAccessCompanyModule($request, $company, 'hr', 'can_view'),
            403,
        );

        $year = (int) ($request->validate(['year' => ['nullable', 'integer', 'min:2020', 'max:2100']])['year'] ?? now()->year);

        $employees = Employee::query()
            ->where('company_id', $company->id)
            ->orderBy('last_name')
            ->get(['id', 'matricule', 'first_name', 'last_name', 'hire_date'])
            ->map(fn (Employee $e) => [
                'id' => $e->id,
                'name' => "{$e->matricule} — {$e->first_name} {$e->last_name}",
                'hire_date' => $e->hire_date?->toDateString(),
            ]);

        $timeEntries = DB::table('time_entries')
            ->join('employees', 'time_entries.employee_id', '=', 'employees.id')
            ->where('time_entries.company_id', $company->id)
            ->orderByDesc('time_entries.work_date')
            ->limit(100)
            ->get([
                'time_entries.*',
                DB::raw("employees.first_name || ' ' || employees.last_name as employee_name"),
            ]);

        $loans = DB::table('employee_loans')
            ->join('employees', 'employee_loans.employee_id', '=', 'employees.id')
            ->where('employee_loans.company_id', $company->id)
            ->orderByDesc('employee_loans.id')
            ->get([
                'employee_loans.*',
                DB::raw("employees.first_name || ' ' || employees.last_name as employee_name"),
            ]);

        $settlements = DB::table('end_of_contract_settlements')
            ->join('employees', 'end_of_contract_settlements.employee_id', '=', 'employees.id')
            ->where('end_of_contract_settlements.company_id', $company->id)
            ->orderByDesc('end_of_contract_settlements.id')
            ->get([
                'end_of_contract_settlements.*',
                DB::raw("employees.first_name || ' ' || employees.last_name as employee_name"),
            ]);

        return Inertia::render('Payroll/CiSuite', [
            'initialTab' => $request->query('tab', 'pointage'),
            'year' => $year,
            'employees' => $employees,
            'timeEntries' => $timeEntries,
            'loans' => $loans,
            'settlements' => $settlements,
            'statutory' => $this->statutory->build($company, $year),
        ]);
    }

    public function storeTimeEntry(Request $request)
    {
        $company = $this->currentCompany($request);
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'min:1'],
            'work_date' => ['required', 'date'],
            'hours_worked' => ['required', 'numeric', 'min:0', 'max:24'],
            'overtime_15' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'overtime_50' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'overtime_75' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'overtime_100' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'absence_hours' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        abort_unless(Employee::where('company_id', $company->id)->whereKey($data['employee_id'])->exists(), 404);

        DB::table('time_entries')->insert([
            'company_id' => $company->id,
            'employee_id' => $data['employee_id'],
            'work_date' => $data['work_date'],
            'hours_worked' => $data['hours_worked'],
            'overtime_15' => $data['overtime_15'] ?? 0,
            'overtime_50' => $data['overtime_50'] ?? 0,
            'overtime_75' => $data['overtime_75'] ?? 0,
            'overtime_100' => $data['overtime_100'] ?? 0,
            'absence_hours' => $data['absence_hours'] ?? 0,
            'source' => 'manual',
            'note' => $data['note'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Pointage enregistré.');
    }

    public function syncOvertimeToPayroll(Request $request)
    {
        $company = $this->currentCompany($request);
        $data = $request->validate(['period' => ['required', 'regex:/^\d{4}-\d{2}$/']]);
        $start = Carbon::parse($data['period'] . '-01')->startOfMonth()->toDateString();
        $end = Carbon::parse($data['period'] . '-01')->endOfMonth()->toDateString();

        $totals = DB::table('time_entries')
            ->where('company_id', $company->id)
            ->whereBetween('work_date', [$start, $end])
            ->groupBy('employee_id')
            ->select(
                'employee_id',
                DB::raw('SUM(overtime_15) as hs15'),
                DB::raw('SUM(overtime_50) as hs50'),
                DB::raw('SUM(overtime_75) as hs75'),
                DB::raw('SUM(overtime_100) as hs100'),
            )
            ->get();

        $created = 0;
        $map = ['hs15' => ['HS15', 'Heures sup. 15%'], 'hs50' => ['HS50', 'Heures sup. 50%'], 'hs75' => ['HS75', 'Heures sup. 75%'], 'hs100' => ['HS100', 'Heures sup. 100%']];
        foreach ($totals as $row) {
            foreach ($map as $col => [$code, $name]) {
                $qty = (float) $row->{$col};
                if ($qty <= 0) {
                    continue;
                }
                $item = PayItem::firstOrCreate(
                    ['company_id' => $company->id, 'code' => $code],
                    ['name' => $name, 'type' => 'earning', 'is_taxable' => true, 'is_social' => true, 'is_active' => true],
                );
                PayrollVariable::updateOrCreate(
                    [
                        'company_id' => $company->id,
                        'employee_id' => $row->employee_id,
                        'pay_item_id' => $item->id,
                        'effective_date' => $end,
                    ],
                    [
                        'quantity' => $qty,
                        'amount' => 0,
                        'description' => "Import pointage {$data['period']} ({$qty}h)",
                    ],
                );
                $created++;
            }
        }

        return back()->with('success', "{$created} variable(s) d’heures supplémentaires injectée(s) en paie pour {$data['period']}.");
    }

    public function storeLoan(Request $request)
    {
        $company = $this->currentCompany($request);
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'min:1'],
            'type' => ['required', 'in:loan,advance'],
            'principal_amount' => ['required', 'numeric', 'min:1'],
            'monthly_deduction' => ['required', 'numeric', 'min:1'],
            'start_period' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'post_accounting' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        abort_unless(Employee::where('company_id', $company->id)->whereKey($data['employee_id'])->exists(), 404);

        DB::transaction(function () use ($company, $data): void {
            $entryId = null;
            if (! empty($data['post_accounting'])) {
                $chart = ChartAccount::firstOrCreate(
                    ['company_id' => $company->id],
                    ['name' => 'Plan SYSCOHADA', 'slug' => 'syscohada', 'standard' => 'SYSCOHADA', 'is_active' => true],
                );
                $journal = Journal::firstOrCreate(
                    ['company_id' => $company->id, 'code' => 'OD'],
                    ['name' => 'Opérations diverses', 'type' => 'general', 'is_active' => true],
                );
                $acc421 = Account::firstOrCreate(
                    ['company_id' => $company->id, 'number' => '421000'],
                    ['chart_account_id' => $chart->id, 'name' => 'Personnel — avances et acomptes', 'class_number' => 4, 'type' => 'asset', 'is_active' => true],
                );
                $acc521 = Account::firstOrCreate(
                    ['company_id' => $company->id, 'number' => '521000'],
                    ['chart_account_id' => $chart->id, 'name' => 'Banque locale', 'class_number' => 5, 'type' => 'bank', 'is_active' => true],
                );
                $entry = JournalEntry::create([
                    'company_id' => $company->id,
                    'journal_id' => $journal->id,
                    'entry_date' => now()->toDateString(),
                    'reference' => 'AV-' . now()->format('Ymd-His'),
                    'description' => $data['type'] === 'advance' ? 'Avance sur salaire' : 'Prêt salarié',
                    'status' => 'posted',
                    'total_debit' => $data['principal_amount'],
                    'total_credit' => $data['principal_amount'],
                ]);
                JournalItem::create(['journal_entry_id' => $entry->id, 'account_id' => $acc421->id, 'debit' => $data['principal_amount'], 'credit' => 0, 'description' => 'Avance / Prêt personnel (421)']);
                JournalItem::create(['journal_entry_id' => $entry->id, 'account_id' => $acc521->id, 'debit' => 0, 'credit' => $data['principal_amount'], 'description' => 'Décaissement avance/prêt']);
                $entryId = $entry->id;
            }

            $prefix = $data['type'] === 'advance' ? 'AVC' : 'PRT';
            DB::table('employee_loans')->insert([
                'company_id' => $company->id,
                'employee_id' => $data['employee_id'],
                'reference' => $prefix . '-' . now()->format('Ymd') . '-' . random_int(100, 999),
                'type' => $data['type'],
                'principal_amount' => $data['principal_amount'],
                'monthly_deduction' => min((float) $data['monthly_deduction'], (float) $data['principal_amount']),
                'remaining_balance' => $data['principal_amount'],
                'start_period' => $data['start_period'],
                'status' => 'active',
                'accounting_entry_id' => $entryId,
                'notes' => $data['notes'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return back()->with('success', 'Prêt / acompte enregistré.');
    }

    public function deductLoanRepayment(Request $request, int $loanId)
    {
        $company = $this->currentCompany($request);
        $data = $request->validate(['period' => ['required', 'regex:/^\d{4}-\d{2}$/']]);

        DB::transaction(function () use ($company, $loanId, $data): void {
            $loan = DB::table('employee_loans')
                ->where('company_id', $company->id)
                ->where('id', $loanId)
                ->lockForUpdate()
                ->first();
            abort_unless($loan && $loan->status === 'active', 404, 'Prêt introuvable ou déjà soldé.');

            $amount = min((float) $loan->monthly_deduction, (float) $loan->remaining_balance);
            $remaining = round((float) $loan->remaining_balance - $amount, 2);

            DB::table('employee_loan_repayments')->insert([
                'company_id' => $company->id,
                'employee_loan_id' => $loan->id,
                'period' => $data['period'],
                'amount' => $amount,
                'paid_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('employee_loans')->where('id', $loan->id)->update([
                'remaining_balance' => $remaining,
                'status' => $remaining <= 0.005 ? 'settled' : 'active',
                'updated_at' => now(),
            ]);
        });

        return back()->with('success', 'Échéance retenue sur le solde du prêt.');
    }

    public function storeSettlement(Request $request)
    {
        $company = $this->currentCompany($request);
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'min:1'],
            'termination_date' => ['required', 'date'],
            'reason' => ['required', 'in:resignation,dismissal,retirement,mutual,end_cdd'],
            'years_of_service' => ['required', 'numeric', 'min:0', 'max:60'],
            'average_monthly_salary' => ['required', 'numeric', 'min:0'],
            'leave_days_remaining' => ['required', 'numeric', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        abort_unless(Employee::where('company_id', $company->id)->whereKey($data['employee_id'])->exists(), 404);

        $calc = $this->statutory->calculateSettlement(
            (float) $data['average_monthly_salary'],
            (float) $data['years_of_service'],
            $data['reason'],
            (float) $data['leave_days_remaining'],
        );

        DB::table('end_of_contract_settlements')->insert([
            'company_id' => $company->id,
            'employee_id' => $data['employee_id'],
            'termination_date' => $data['termination_date'],
            'reason' => $data['reason'],
            'years_of_service' => $data['years_of_service'],
            'average_monthly_salary' => $data['average_monthly_salary'],
            'leave_days_remaining' => $data['leave_days_remaining'],
            'severance_pay' => $calc['severance_pay'],
            'notice_pay' => $calc['notice_pay'],
            'leave_pay' => $calc['leave_pay'],
            'total_gross' => $calc['total_gross'],
            'status' => 'draft',
            'notes' => $data['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', "Solde de tout compte calculé ({$calc['total_gross']}).");
    }

    public function downloadWorkCertificate(Request $request, int $settlementId)
    {
        $company = $this->currentCompany($request);
        $settlement = DB::table('end_of_contract_settlements')
            ->join('employees', 'end_of_contract_settlements.employee_id', '=', 'employees.id')
            ->where('end_of_contract_settlements.company_id', $company->id)
            ->where('end_of_contract_settlements.id', $settlementId)
            ->first([
                'end_of_contract_settlements.*',
                'employees.first_name',
                'employees.last_name',
                'employees.matricule',
                'employees.hire_date',
            ]);
        abort_unless($settlement, 404);

        $pdf = Pdf::loadView('documents.work-certificate-pdf', [
            'company' => $company,
            'settlement' => $settlement,
        ])->setPaper('a4', 'portrait');

        return $pdf->download('certificat-travail-' . $settlement->matricule . '.pdf');
    }

    public function exportStatutory(Request $request, string $format): StreamedResponse|\Illuminate\Http\Response
    {
        $company = $this->currentCompany($request);
        $year = (int) ($request->query('year') ?: now()->year);
        $report = $this->statutory->build($company, $year);

        if ($format === 'pdf') {
            $pdf = Pdf::loadView('documents.ci-statutory-pdf', [
                'company' => $company,
                'report' => $report,
            ])->setPaper('a4', 'landscape');

            return $pdf->download("etats-cnps-fdfp-301-{$year}.pdf");
        }

        return response()->streamDownload(function () use ($report): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['matricule', 'nom_complet', 'numero_cnps', 'mois', 'brut_annuel', 'imposable', 'its', 'cnps_patronale', 'net_annuel'], ',', '"', '', "\r\n");
            foreach ($report['employees'] as $emp) {
                fputcsv($out, [
                    $emp['matricule'],
                    $emp['full_name'],
                    $emp['cnps_number'],
                    $emp['months'],
                    $emp['annual_gross'],
                    $emp['annual_taxable'],
                    $emp['annual_its'],
                    $emp['annual_employer_cnps'],
                    $emp['annual_net'],
                ], ',', '"', '', "\r\n");
            }
            fclose($out);
        }, "disa-cnps-301-{$year}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
