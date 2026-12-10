<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Hr\Models\Employee;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\Payslip;
use App\Modules\Payroll\Models\PayslipItem;
use App\Modules\Payroll\Models\PayrollVariable;
use App\Modules\Payroll\Services\Exceptions\PayrollEngineException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class PayrollEngine
{
    public function __construct(private PayrollRulesService $rulesService)
    {
    }

    public function calculatePayRun(PayRun $payRun): void
    {
        DB::transaction(function () use ($payRun) {
            $payRun = PayRun::query()
                ->with('company')
                ->lockForUpdate()
                ->findOrFail($payRun->id);
            if (! $payRun->isDraft() && ! $payRun->isCalculated()) {
                throw new PayrollEngineException("La période de paie ne peut être calculée que si elle est au statut 'draft' ou 'calculated'.");
            }

            $rules = $this->rulesService->forCompany($payRun->company);
            $payRun->payslips()->delete(); // Recalcul propre
            $company = $payRun->company;

            $employees = Employee::where('company_id', $company->id)
                ->where('status', 'active')->get();

            foreach ($employees as $employee) {
                $this->calculatePayslip($payRun, $employee, $rules);
            }

            $payRun->status = 'calculated';
            $payRun->payroll_rules_snapshot = [
                'source' => $rules['source'],
                'provisional' => $rules['provisional'],
                'calculated_at' => now()->toISOString(),
                'rules' => $rules,
            ];
            $payRun->save();

            activity()->performedOn($payRun)->causedBy(auth()->user())->log('Calcul de la période de paie terminé');
        });
    }

    protected function calculatePayslip(PayRun $payRun, Employee $employee, array $rules): Payslip
    {
        $payslip = Payslip::create([
            'company_id' => $employee->company_id, 'pay_run_id' => $payRun->id,
            'employee_id' => $employee->id, 'status' => 'calculated',
            'period_start' => $payRun->period_start, 'period_end' => $payRun->period_end,
        ]);

        // Trouver le contrat actif sur la période
        $contract = $employee->contracts()
            ->where('status', 'active')
            ->where('start_date', '<=', $payRun->period_end)
            ->where(function ($query) use ($payRun) {
                $query->whereNull('end_date')->orWhere('end_date', '>=', $payRun->period_start);
            })->orderByDesc('start_date')->first();

        if (!$contract) return $payslip;
        $contract->loadMissing('contractType');

        $baseSalary = (float) $contract->base_salary;
        $payslip->base_salary = $baseSalary;
        $earnings = [];
        $deductions = [];
        $taxCredits = [];
        $employeeContributions = [];
        $employerContributions = [];

        $salaryParts = (float) ($contract->salaire_categoriel ?? 0) + (float) ($contract->sursalaire ?? 0);
        if (
            $contract->salaire_categoriel !== null
            && $contract->sursalaire !== null
            && abs($salaryParts - $baseSalary) < 0.01
        ) {
            $this->addEarning($earnings, $this->systemPayItem($employee, 'SALAIRE_CATEGORIEL', 'Salaire catégoriel', 'earning', true, true), (float) $contract->salaire_categoriel, true, true, $baseSalary);
            $this->addEarning($earnings, $this->systemPayItem($employee, 'SURSALAIRE', 'Sursalaire', 'earning', true, true), (float) $contract->sursalaire, true, true, $baseSalary);
        } elseif ($baseSalary > 0) {
            $this->addEarning($earnings, $this->systemPayItem($employee, 'SALAIRE_BASE', 'Salaire de base', 'earning', true, true), $baseSalary, true, true, $baseSalary);
        }

        $payItems = PayItem::query()
            ->where(fn ($query) => $query->whereNull('company_id')->orWhere('company_id', $employee->company_id))
            ->where('is_active', true)
            ->whereIn('type', ['earning', 'deduction'])
            ->orderByRaw('company_id IS NULL')
            ->orderBy('display_order')
            ->get()
            ->unique('code');

        foreach ($payItems as $item) {
            if ($this->isCalculatedByRule($item->code)) {
                continue;
            }

            $rate = $item->getActiveRateForDate($payRun->period_start);
            if (!$rate) {
                continue;
            }

            $baseAmount = $item->base_type === 'gross_salary'
                ? $this->sumEarnings($earnings)
                : $baseSalary;
            if ($rate->ceiling !== null) {
                $baseAmount = min($baseAmount, (float) $rate->ceiling);
            }

            $amount = 0.0;
            if ($item->calculation_method === 'fixed') {
                $amount = (float) ($rate->fixed_amount ?? 0);
            } elseif (str_contains($item->calculation_method, 'percentage')) {
                $amount = $baseAmount * ((float) ($rate->rate ?? 0) / 100);
            }

            if ($amount <= 0) {
                continue;
            }

            if ($item->type === 'earning') {
                $this->addConfiguredEarning($earnings, $employee, $item, $amount, $baseAmount, $rate->rate, $rules);
            } else {
                $deductions[] = $this->line($item, 'deduction', $baseAmount, $rate->rate, $amount);
            }
        }

        $variables = PayrollVariable::query()
            ->where('company_id', $payRun->company_id)
            ->where('employee_id', $employee->id)
            ->where(fn ($query) => $query->where('pay_run_id', $payRun->id)->orWhereNull('pay_run_id'))
            ->whereBetween('effective_date', [$payRun->period_start, $payRun->period_end])
            ->with('payItem')
            ->get();
        $overtimeVariables = [];

        foreach ($variables as $variable) {
            $item = $variable->payItem;
            if (!$item || !$item->is_active) {
                continue;
            }

            $code = strtoupper(str_replace('-', '_', $item->code));
            if (preg_match('/^(?:HEURES_SUP|HS)_?T?([1-4])$/', $code, $matches)) {
                $overtimeVariables[] = [$variable, $item, (int) $matches[1]];
                continue;
            }

            if (in_array($code, ['ABSENCE_JOURS', 'RETARD_HEURES'], true)) {
                $hoursPerDay = (float) $rules['monthly_work_hours'] / (float) $rules['work_days_per_month'];
                $absenceHours = $code === 'ABSENCE_JOURS'
                    ? (float) $variable->quantity * $hoursPerDay
                    : (float) $variable->quantity;
                $amount = $variable->quantity !== null
                    ? round($baseSalary / (float) $rules['monthly_work_hours'] * $absenceHours, 0)
                    : (float) $variable->amount;
                if ($amount > 0) {
                    $earnings[] = $this->line($item, 'earning', $baseSalary, null, -$amount, true, true, 'Retenue pour absences et retards');
                }
                continue;
            }

            $amount = (float) $variable->amount;
            if ($amount <= 0) {
                continue;
            }

            if ($item->type === 'earning') {
                $this->addConfiguredEarning($earnings, $employee, $item, $amount, $baseSalary, null, $rules);
            } elseif ($item->type === 'deduction') {
                $deductions[] = $this->line($item, 'deduction', $amount, null, $amount);
            }
        }

        $overtimeBase = $baseSalary + (float) collect($earnings)
            ->filter(fn (array $line) => str_contains(strtoupper($line['item']->code), 'RESPONSABILITE')
                || str_contains(strtoupper($line['item']->code), 'REPRESENTATION'))
            ->sum('amount');
        foreach ($overtimeVariables as [$variable, $item, $tier]) {
            $hours = (float) ($variable->quantity ?? 0);
            $hourlyBase = $overtimeBase / (float) $rules['monthly_work_hours'];
            $rate = (float) $rules['overtime_rates'][$tier - 1];
            $amount = $hours > 0
                ? round($hourlyBase * $hours * (1 + $rate / 100), 0)
                : (float) $variable->amount;
            if ($amount > 0) {
                $earnings[] = $this->line($item, 'earning', $hourlyBase, $rate, $amount, true, true);
            }
        }

        $hasSeniorityVariable = $variables->contains(
            fn ($variable) => str_contains(strtoupper($variable->payItem?->code ?? ''), 'ANCIENNETE')
        );
        if (!$hasSeniorityVariable) {
            $seniorityDate = $employee->seniority_date ?? $employee->hire_date;
            if ($seniorityDate && CarbonImmutable::parse($seniorityDate)->lessThanOrEqualTo($payRun->period_end)) {
                $completedYears = CarbonImmutable::parse($seniorityDate)->diffInYears($payRun->period_end);
                $minimumYears = (int) $rules['seniority']['minimum_completed_years'];
                if ($completedYears >= $minimumYears) {
                    $rate = min(
                        (float) $rules['seniority']['maximum_rate'],
                        $completedYears * (float) $rules['seniority']['rate_per_year']
                    );
                    $amount = round($baseSalary * $rate / 100, 0);
                    if ($amount > 0) {
                        $item = $this->systemPayItem($employee, 'PRIME_ANCIENNETE', 'Prime d’ancienneté', 'earning', true, true);
                        $earnings[] = $this->line($item, 'earning', $baseSalary, $rate, $amount, true, true);
                    }
                }
            }
        }

        $taxableGross = round(collect($earnings)->where('taxable', true)->sum('amount'), 2);
        $nonTaxableGross = round(collect($earnings)->where('taxable', false)->sum('amount'), 2);
        $contributionBase = max(0, round(collect($earnings)->where('subject_to_contributions', true)->sum('amount'), 2));
        if ($taxableGross < 0 || $nonTaxableGross < 0) {
            throw new PayrollEngineException("Les retenues d'absence dépassent la rémunération de {$employee->full_name}.");
        }

        if ($contract->has_cnps) {
            $retirementBase = min($contributionBase, (float) $rules['cnps']['retirement_ceiling']);
            $employeeRetirementBase = min($taxableGross, (float) $rules['cnps']['retirement_ceiling']);
            $familyAccidentBase = min($contributionBase, (float) $rules['cnps']['family_and_accident_ceiling']);
            $employeeRetirement = round($employeeRetirementBase * (float) $rules['cnps']['employee_retirement_rate'] / 100, 0);
            $employerRetirement = round($retirementBase * (float) $rules['cnps']['employer_retirement_rate'] / 100, 0);
            $familyBenefits = round($familyAccidentBase * (float) $rules['cnps']['family_benefits_rate'] / 100, 0);
            $workAccident = round($familyAccidentBase * (float) $rules['cnps']['work_accident_rate'] / 100, 0);

            $employeeContributions[] = $this->generatedLine($employee, 'CNPS_RET_SAL', 'CNPS retraite (part salariale)', $employeeRetirementBase, $rules['cnps']['employee_retirement_rate'], $employeeRetirement, 'employee_contribution');
            $employerContributions[] = $this->generatedLine($employee, 'CNPS_RET_PAT', 'CNPS retraite (part patronale)', $retirementBase, $rules['cnps']['employer_retirement_rate'], $employerRetirement, 'employer_contribution');
            $employerContributions[] = $this->generatedLine($employee, 'CNPS_PF_PAT', 'CNPS prestations familiales', $familyAccidentBase, $rules['cnps']['family_benefits_rate'], $familyBenefits, 'employer_contribution');
            $employerContributions[] = $this->generatedLine($employee, 'CNPS_AT_PAT', 'CNPS accident du travail', $familyAccidentBase, $rules['cnps']['work_accident_rate'], $workAccident, 'employer_contribution');
        }

        if ($contract->has_cmu) {
            $cmuAmount = (float) $rules['cmu']['monthly_per_affiliated_employee'];
            $employeeShare = (float) $rules['cmu']['employee_share_percent'];
            $employerShare = 100 - $employeeShare;
            $cmuEmployee = round($cmuAmount * $employeeShare / 100, 0);
            $cmuEmployer = $cmuAmount - $cmuEmployee;
            $employeeShareLabel = rtrim(rtrim(number_format($employeeShare, 2, ',', ' '), '0'), ',');
            $employerShareLabel = rtrim(rtrim(number_format($employerShare, 2, ',', ' '), '0'), ',');
            $employeeContributions[] = $this->generatedLine($employee, 'CMU_SAL', "CMU — part salariale ({$employeeShareLabel} %)", $cmuAmount, $employeeShare, $cmuEmployee, 'employee_contribution');
            $employerContributions[] = $this->generatedLine($employee, 'CMU_PAT', "CMU — part patronale ({$employerShareLabel} %)", $cmuAmount, $employerShare, $cmuEmployer, 'employer_contribution');
        }

        $trainingBase = max(0, $taxableGross);
        $employerContributions[] = $this->generatedLine($employee, 'FDFP_APPRENTISSAGE', 'Taxe d’apprentissage', $trainingBase, $rules['fdfp']['apprenticeship_rate'], round($trainingBase * (float) $rules['fdfp']['apprenticeship_rate'] / 100, 0), 'employer_contribution');
        $employerContributions[] = $this->generatedLine($employee, 'FDFP_FORMATION', 'Formation professionnelle continue (FPC)', $trainingBase, $rules['fdfp']['continuing_training_rate'], round($trainingBase * (float) $rules['fdfp']['continuing_training_rate'] / 100, 0), 'employer_contribution');

        $contractType = mb_strtolower(($contract->contractType?->name ?? '') . ' ' . ($contract->contractType?->code ?? ''));
        $nationality = mb_strtolower(trim($employee->nationality ?? ''));
        $isIvorianNationality = preg_match('/ivoir|ivory coast|c[oô]te d.?ivoire|^(ci|225)$/u', $nationality) === 1;
        $isExpatriate = str_contains($contractType, 'expatri')
            || ($nationality !== '' && ! $isIvorianNationality);
        $employerRate = (float) $rules['employer_contribution'][$isExpatriate ? 'expatriate_rate' : 'local_rate'];
        $employerContributions[] = $this->generatedLine(
            $employee,
            'CONTRIBUTION_EMPLOYEUR',
            'Contribution employeur (CE)',
            $trainingBase,
            $employerRate,
            round($trainingBase * $employerRate / 100, 0),
            'employer_contribution'
        );

        $employeeCnps = collect($employeeContributions)
            ->filter(fn (array $line) => str_starts_with($line['item']->code, 'CNPS_'))
            ->sum('amount');
        $taxableIncome = max(0, $taxableGross - ($rules['its']['deduct_employee_cnps'] ? $employeeCnps : 0));
        $incomeTaxBreakdown = $this->calculateIncomeTaxBreakdown($taxableIncome, $employee, $rules['its']);
        $incomeTax = $incomeTaxBreakdown['net_tax'];
        if ($incomeTaxBreakdown['ricf'] > 0) {
            $ricfItem = $this->systemPayItem($employee, 'RICF', 'RICF — réduction de l’impôt pour charges de famille', 'tax_credit');
            $taxCredits[] = $this->line(
                $ricfItem,
                'tax_credit',
                $taxableIncome,
                null,
                $incomeTaxBreakdown['ricf']
            );
        }
        $displayRate = $rules['its']['display_rate_percent']
            ?? $this->incomeTaxRate($taxableIncome, $rules['its']['brackets']);
        $taxItem = $this->systemPayItem($employee, 'ITS', 'Impôt sur les traitements et salaires (ITS)', 'tax');
        $deductions[] = $this->line($taxItem, 'tax', $taxableIncome, $displayRate ?? $effectiveRate, $incomeTax);

        foreach (array_merge($earnings, $employeeContributions, $employerContributions, $taxCredits, $deductions) as $line) {
            PayslipItem::create([
                'payslip_id' => $payslip->id,
                'pay_item_id' => $line['item']->id,
                'name' => $line['name'],
                'type' => $line['type'],
                'base_amount' => $line['base_amount'],
                'rate' => $line['rate'],
                'amount' => round($line['amount'], 2),
                'is_earning' => $line['type'] === 'earning',
                'display_order' => $line['display_order'],
            ]);
        }

        $totalEarnings = $taxableGross + $nonTaxableGross;
        $totalDeductions = round(
            collect($employeeContributions)->sum('amount') + collect($deductions)->sum('amount'),
            2
        );
        $netSalary = round($totalEarnings - $totalDeductions, 2);
        if ($netSalary < 0) {
            throw new PayrollEngineException("Les retenues dépassent le net disponible de {$employee->full_name}.");
        }
        $totalEmployerContributions = round(collect($employerContributions)->sum('amount'), 2);

        $payslip->update([
            'gross_salary' => $totalEarnings, 'total_earnings' => $totalEarnings,
            'total_deductions' => $totalDeductions, 'net_salary' => $netSalary,
            'employer_contributions' => $totalEmployerContributions,
            'taxable_income' => $taxableIncome, 'income_tax' => $incomeTax,
        ]);

        return $payslip;
    }

    private function addConfiguredEarning(array &$earnings, Employee $employee, PayItem $item, float $amount, float $base, ?float $rate, array $rules): void
    {
        $code = strtoupper($item->code);
        if (str_contains($code, 'TRANSPORT')) {
            $exempt = min($amount, (float) $rules['transport_tax_free_ceiling']);
            $taxable = $amount - $exempt;
            if ($exempt > 0) {
                $exemptItem = $this->systemPayItem($employee, 'TRANSPORT_NON_TAXABLE', 'Prime de transport (part exonérée)', 'earning', false, false);
                $this->addEarning($earnings, $exemptItem, $exempt, false, false, $base);
            }
            if ($taxable > 0) {
                $taxableItem = $this->systemPayItem($employee, 'TRANSPORT_TAXABLE', 'Prime de transport (excédent imposable)', 'earning', true, true);
                $this->addEarning($earnings, $taxableItem, $taxable, true, true, $base, $rate);
            }
            return;
        }

        $taxable = (bool) $item->is_taxable;
        $subjectToContributions = (bool) $item->is_subject_to_contributions;
        if (str_contains($code, 'REPRESENTATION') && ! $rules['representation_is_taxable']) {
            $taxable = false;
            $subjectToContributions = false;
        }

        $this->addEarning($earnings, $item, $amount, $taxable, $subjectToContributions, $base, $rate);
    }

    private function addEarning(array &$earnings, PayItem $item, float $amount, bool $taxable, bool $subjectToContributions, float $base, ?float $rate = null): void
    {
        $earnings[] = $this->line($item, 'earning', $base, $rate, $amount, $taxable, $subjectToContributions);
    }

    private function generatedLine(Employee $employee, string $code, string $name, float $base, float $rate, float $amount, string $type): array
    {
        return $this->line($this->systemPayItem($employee, $code, $name, $type), $type, $base, $rate, $amount);
    }

    private function line(PayItem $item, string $type, float $base, ?float $rate, float $amount, bool $taxable = false, bool $subjectToContributions = false, ?string $name = null): array
    {
        return [
            'item' => $item,
            'name' => $name ?? $item->name,
            'type' => $type,
            'base_amount' => $base,
            'rate' => $rate,
            'amount' => $amount,
            'taxable' => $taxable,
            'subject_to_contributions' => $subjectToContributions,
            'display_order' => $item->display_order,
        ];
    }

    private function systemPayItem(
        Employee $employee,
        string $code,
        string $name,
        string $type = 'earning',
        bool $isTaxable = false,
        bool $subjectToContributions = false,
    ): PayItem
    {
        $existing = PayItem::query()
            ->where('code', $code)
            ->where(fn ($query) => $query->where('company_id', $employee->company_id)->orWhereNull('company_id'))
            ->orderByRaw('company_id IS NULL')
            ->first();

        if ($existing) {
            if ($existing->type === 'earning') {
                $existing->forceFill([
                    'is_taxable' => $isTaxable,
                    'is_subject_to_contributions' => $subjectToContributions,
                ])->save();
            }
            return $existing;
        }

        return PayItem::create([
            'company_id' => $employee->company_id,
            'code' => $code,
            'name' => $name,
            'type' => $type,
            'calculation_method' => 'formula',
            'base_type' => 'gross',
            'is_taxable' => $isTaxable,
            'is_subject_to_contributions' => $subjectToContributions,
            'is_visible_on_payslip' => true,
            'display_order' => 100,
            'is_active' => true,
        ]);
    }

    private function sumEarnings(array $earnings): float
    {
        return (float) collect($earnings)->sum('amount');
    }

    private function isCalculatedByRule(string $code): bool
    {
        return preg_match('/^(?:SALAIRE_BASE|SALAIRE_CATEGORIEL|SURSALAIRE|ITS|RICF|CNPS_|CMU_|FDFP_|CONTRIBUTION_EMPLOYEUR|PRIME_ANCIENNETE|HEURES_SUP|HS_)/i', $code) === 1;
    }

    private function calculateIncomeTaxBreakdown(float $taxableIncome, Employee $employee, array $rules): array
    {
        $rate = $this->incomeTaxRate($taxableIncome, $rules['brackets']);
        $grossTax = $taxableIncome * ($rate / 100);
        $taxParts = min($employee->taxParts(), (float) $rules['maximum_tax_parts']);
        $eligibleHalfParts = max(0, ($taxParts - 1) / 0.5);
        $maximumHalfParts = max(0, ((float) $rules['maximum_tax_parts'] - 1) / 0.5);
        $eligibleRicf = min($eligibleHalfParts, $maximumHalfParts) * (float) $rules['ricf_per_half_part'];
        $ricf = min($eligibleRicf, $grossTax);
        $roundingDecimals = (int) $rules['rounding_decimals'];

        return [
            'gross_tax' => round($grossTax, $roundingDecimals),
            'ricf' => round($ricf, $roundingDecimals),
            'net_tax' => round(max(0, $grossTax - $ricf), $roundingDecimals),
        ];
    }

    private function incomeTaxRate(float $taxableIncome, array $brackets): float
    {
        foreach ($brackets as $bracket) {
            if ($bracket['upper'] === null || $taxableIncome <= (float) $bracket['upper']) {
                return (float) $bracket['marginal_rate'];
            }
        }

        return 0.0;
    }
}
