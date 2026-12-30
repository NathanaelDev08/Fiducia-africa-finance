<?php

namespace App\Modules\Payroll\Services;

use App\Models\Company;
use Illuminate\Support\Facades\DB;

class CiStatutoryReportService
{
    /**
     * Génère les données agrégées DISA/CNPS, FDFP (TA 0.4% + FPC 1.2%) et État 301/ITS.
     */
    public function build(Company $company, int $year): array
    {
        $start = "{$year}-01-01";
        $end = "{$year}-12-31";

        $rows = DB::table('payslips')
            ->join('employees', 'payslips.employee_id', '=', 'employees.id')
            ->where('payslips.company_id', $company->id)
            ->whereBetween('payslips.period_start', [$start, $end])
            ->groupBy(
                'employees.id',
                'employees.matricule',
                'employees.first_name',
                'employees.last_name',
                'employees.cnps_number',
            )
            ->select(
                'employees.id',
                'employees.matricule',
                'employees.first_name',
                'employees.last_name',
                'employees.cnps_number',
                DB::raw('COUNT(payslips.id) as months_count'),
                DB::raw('SUM(payslips.gross_salary) as annual_gross'),
                DB::raw('SUM(payslips.taxable_income) as annual_taxable'),
                DB::raw('SUM(payslips.income_tax) as annual_its'),
                DB::raw('SUM(payslips.employer_contributions) as annual_employer_cnps'),
                DB::raw('SUM(payslips.net_salary) as annual_net'),
            )
            ->orderBy('employees.last_name')
            ->get();

        $totalGross = round((float) $rows->sum('annual_gross'), 2);
        $totalTaxable = round((float) $rows->sum('annual_taxable'), 2);
        $totalIts = round((float) $rows->sum('annual_its'), 2);
        $totalEmployer = round((float) $rows->sum('annual_employer_cnps'), 2);

        // Barèmes FDFP Côte d'Ivoire (référence standard)
        $taxeApprentissage = round($totalGross * 0.004, 2); // 0,4 %
        $formationContinue = round($totalGross * 0.012, 2); // 1,2 %

        $employees = $rows->map(fn ($r) => [
            'matricule' => $r->matricule,
            'full_name' => trim($r->first_name . ' ' . $r->last_name),
            'cnps_number' => $r->cnps_number ?: 'Non renseigné',
            'months' => (int) $r->months_count,
            'annual_gross' => round((float) $r->annual_gross, 2),
            'annual_taxable' => round((float) $r->annual_taxable, 2),
            'annual_its' => round((float) $r->annual_its, 2),
            'annual_employer_cnps' => round((float) $r->annual_employer_cnps, 2),
            'annual_net' => round((float) $r->annual_net, 2),
        ])->all();

        return [
            'year' => $year,
            'employees_count' => count($employees),
            'employees' => $employees,
            'disa_cnps' => [
                'masse_salariale' => $totalGross,
                'cotisations_patronales' => $totalEmployer,
            ],
            'fdfp' => [
                'assiette' => $totalGross,
                'taxe_apprentissage_0_4' => $taxeApprentissage,
                'formation_continue_1_2' => $formationContinue,
                'total_fdfp' => round($taxeApprentissage + $formationContinue, 2),
            ],
            'etat_301' => [
                'total_brut' => $totalGross,
                'total_imposable' => $totalTaxable,
                'total_its' => $totalIts,
            ],
        ];
    }

    /**
     * Calcul assisté du Solde de Tout Compte (référence Code du Travail CI).
     */
    public function calculateSettlement(
        float $averageMonthlySalary,
        float $yearsOfService,
        string $reason,
        float $leaveDaysRemaining,
    ): array {
        $severance = 0.0;
        if (in_array($reason, ['dismissal', 'retirement', 'mutual'], true)) {
            $y1 = min(5, max(0, $yearsOfService));
            $y2 = min(5, max(0, $yearsOfService - 5));
            $y3 = max(0, $yearsOfService - 10);
            $severance = ($y1 * 0.30 + $y2 * 0.35 + $y3 * 0.40) * $averageMonthlySalary;
        }

        $noticeMonths = in_array($reason, ['dismissal'], true)
            ? ($yearsOfService >= 10 ? 3 : ($yearsOfService >= 6 ? 2 : 1))
            : 0;
        $noticePay = $noticeMonths * $averageMonthlySalary;
        $leavePay = ($averageMonthlySalary / 30) * max(0, $leaveDaysRemaining);

        $severance = round($severance, 2);
        $noticePay = round($noticePay, 2);
        $leavePay = round($leavePay, 2);

        return [
            'severance_pay' => $severance,
            'notice_pay' => $noticePay,
            'leave_pay' => $leavePay,
            'total_gross' => round($severance + $noticePay + $leavePay, 2),
        ];
    }
}
