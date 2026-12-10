<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\PayRun;

class PayrollPreflightService
{
    public function inspect(PayRun $payRun): array
    {
        $payRun->loadMissing('payslips.employee');
        $issues = [];

        if ($payRun->payslips->isEmpty()) {
            $issues[] = ['severity' => 'blocking', 'code' => 'no_payslips', 'message' => 'Aucun bulletin calculé pour cette période.'];
        }

        foreach ($payRun->payslips as $payslip) {
            $employeeName = trim(($payslip->employee?->first_name ?? '') . ' ' . ($payslip->employee?->last_name ?? ''));
            if (! $payslip->employee || $employeeName === '') {
                $issues[] = ['severity' => 'blocking', 'code' => 'missing_employee', 'message' => 'Un bulletin est associé à un employé incomplet ou absent.'];
                continue;
            }

            if ((float) $payslip->gross_salary < 0 || (float) $payslip->net_salary < 0) {
                $issues[] = ['severity' => 'blocking', 'code' => 'negative_salary', 'message' => "Montant négatif détecté pour {$employeeName}."];
            } elseif ((float) $payslip->net_salary > (float) $payslip->gross_salary + 0.01) {
                $issues[] = ['severity' => 'blocking', 'code' => 'net_exceeds_gross', 'message' => "Le net dépasse le brut pour {$employeeName}."];
            } elseif ((float) $payslip->total_deductions > (float) $payslip->gross_salary + 0.01) {
                $issues[] = ['severity' => 'blocking', 'code' => 'deductions_exceed_gross', 'message' => "Les retenues dépassent le brut pour {$employeeName}."];
            } elseif ((float) $payslip->gross_salary === 0.0) {
                $issues[] = ['severity' => 'warning', 'code' => 'zero_gross', 'message' => "Le salaire brut de {$employeeName} est nul; vérifiez ce bulletin."];
            }
        }

        $duplicates = $payRun->payslips
            ->groupBy('employee_id')
            ->filter(fn ($slips) => $slips->count() > 1);
        foreach ($duplicates as $slips) {
            $employee = $slips->first()->employee;
            $name = trim(($employee?->first_name ?? '') . ' ' . ($employee?->last_name ?? ''));
            $issues[] = ['severity' => 'blocking', 'code' => 'duplicate_employee', 'message' => "Plusieurs bulletins existent pour {$name}."];
        }

        return [
            'can_validate' => ! collect($issues)->contains(fn (array $issue) => $issue['severity'] === 'blocking'),
            'issues' => $issues,
        ];
    }
}
