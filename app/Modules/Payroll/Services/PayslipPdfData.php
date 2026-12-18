<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Hr\Models\Employee;
use App\Modules\Payroll\Models\PayrollVariable;
use App\Modules\Payroll\Models\Payslip;
use App\Support\PdfBranding;
use Carbon\Carbon;

class PayslipPdfData
{
    public function build(Payslip $payslip): array
    {
        $payslip->load([
            'company',
            'employee.position',
            'employee.contracts.contractType',
            'employee.children',
            'payRun',
            'items.payItem',
        ]);

        $employee = $payslip->employee;
        $company = $payslip->company;
        $payRun = $payslip->payRun;
        $periodEnd = $payRun?->period_end ?? now();

        $contract = $employee->contracts
            ->sortByDesc('start_date')
            ->first(fn ($c) => $c->status === 'active' && $c->start_date <= $periodEnd)
            ?? $employee->contracts->sortByDesc('start_date')->first();

        $seniority = null;
        $seniorityDate = $employee->seniority_date ?? $employee->hire_date;
        if ($seniorityDate) {
            $diff = $seniorityDate->diff($periodEnd);
            $seniority = ['years' => $diff->y, 'months' => $diff->m];
        }

        $overtimeHours = $payRun
            ? (float) PayrollVariable::where('employee_id', $employee->id)
                ->where(fn ($query) => $query->where('pay_run_id', $payRun->id)->orWhereNull('pay_run_id'))
                ->whereBetween('effective_date', [$payRun->period_start, $payRun->period_end])
                ->whereHas('payItem', fn ($query) => $query
                    ->where('code', 'like', 'HS%')
                    ->orWhere('code', 'like', 'HEURES_SUP%'))
                ->sum('quantity')
            : 0.0;

        $leaveAccrualRate = Employee::ACCRUAL_DAYS_PER_MONTH;
        $year = Carbon::parse($periodEnd)->year;
        $yearStart = Carbon::createFromDate($year, 1, 1);
        $accrualStart = ($employee->hire_date && $employee->hire_date->gt($yearStart))
            ? $employee->hire_date
            : $yearStart;
        $monthsOfService = max(0, min(12, (int) floor($accrualStart->diffInMonths($periodEnd)) + 1));
        $leaveAccrued = round($monthsOfService * $leaveAccrualRate, 3);
        $leaveTakenThisYear = (float) \App\Modules\Hr\Models\Leave::where('employee_id', $employee->id)
            ->where('leave_type', 'annual')
            ->where('status', 'approved')
            ->whereYear('start_date', $year)
            ->sum('days_count');
        $leaveRemaining = max(0, round($leaveAccrued - $leaveTakenThisYear, 3));

        return [
            'payslip' => $payslip,
            'employee' => $employee,
            'company' => $company,
            'brandLogo' => PdfBranding::logo($company),
            'payRun' => $payRun,
            'contract' => $contract,
            'seniority' => $seniority,
            'taxParts' => $employee->taxParts(),
            'overtimeHours' => $overtimeHours,
            'leaveAccrualRate' => $leaveAccrualRate,
            'leaveAccrued' => $leaveAccrued,
            'leaveRemaining' => $leaveRemaining,
            'leaveTakenThisYear' => $leaveTakenThisYear,
        ];
    }
}
