<?php

namespace Tests\Feature;

use App\Modules\Hr\Models\Employee;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\Payslip;
use App\Modules\Payroll\Models\PayslipItem;
use Carbon\Carbon;
use Tests\TestCase;

class PayslipPdfDisplayTest extends TestCase
{
    public function test_demo_payslip_uses_contract_salary_split_and_shows_leave_and_totals(): void
    {
        $html = $this->renderPayslip('custom', '[DÉMO] Prime de transport', 60000, null);

        $this->assertStringContainsString('Salaire catégoriel', $html);
        $this->assertStringContainsString('Sursalaire', $html);
        $this->assertSame(1, substr_count($html, 'Salaire catégoriel'));
        $this->assertStringContainsString('[DÉMO] Prime de transport', $html);
        $this->assertStringContainsString('N° CNPS salarié', $html);
        $this->assertStringContainsString('Mode de règlement', $html);
        $this->assertStringContainsString('Montant', $html);
        $this->assertStringContainsString('Retenues salariales', $html);
        $this->assertStringContainsString('Charges patronales (employeur)', $html);
        $this->assertStringContainsString('[DÉMO] Cotisation CNPS patronale', $html);
        $this->assertStringContainsString('[DÉMO] Accidents du travail', $html);
        $this->assertStringContainsString('Gains non imposables', $html);
        $this->assertStringContainsString('BULLETIN DE PAIE', $html);
        $this->assertStringContainsString('pdf-brand-header', $html);
        $this->assertStringContainsString('pdf-brand-monogram', $html);
        $this->assertStringContainsString('780 000', $html);
        $this->assertStringContainsString('60 060', $html);
        $this->assertStringContainsString('15 600', $html);
        $this->assertStringContainsString('49 140', $html);
        $this->assertStringContainsString('691 860 FCFA', $html);
        $this->assertStringContainsString('2,5 j', $html);
        $this->assertStringContainsString('0 jour', $html);
        $this->assertStringNotContainsString('2,500', $html);
    }

    public function test_base_salary_pay_item_does_not_duplicate_the_salary_row(): void
    {
        $html = $this->renderPayslip('base_salary', 'Salaire de base', 720000, 100);

        $this->assertSame(1, substr_count($html, 'Salaire de base'));
        $this->assertStringNotContainsString('Salaire catégoriel', $html);
    }

    public function test_contract_salary_split_is_not_used_when_it_does_not_match_the_calculated_base(): void
    {
        $html = $this->renderPayslip('custom', '[DÉMO] Prime de transport', 60000, null, 700000, 1000);

        $this->assertStringContainsString('Salaire de base', $html);
        $this->assertStringNotContainsString('Salaire catégoriel', $html);
        $this->assertStringNotContainsString('Sursalaire', $html);
    }

    private function renderPayslip(
        string $baseType,
        string $itemName,
        float $amount,
        ?float $rate,
        float $categorySalary = 650000,
        float $sursalaire = 70000,
    ): string {
        $item = new PayslipItem([
            'name' => $itemName,
            'type' => 'earning',
            'base_amount' => $amount,
            'rate' => $rate,
            'amount' => $amount,
            'is_earning' => true,
            'display_order' => 1,
        ]);
        $item->setRelation('payItem', new PayItem([
            'base_type' => $baseType,
            'is_taxable' => true,
        ]));

        $payslip = new Payslip([
            'base_salary' => 720000,
            'gross_salary' => 780000,
            'total_deductions' => 88140,
            'taxable_income' => 730860,
            'employer_contributions' => 75660,
            'net_salary' => 691860,
        ]);
        $deductions = collect([
            new PayslipItem([
                'name' => '[DÉMO] Cotisation CNPS salariale',
                'type' => 'employee_contribution',
                'base_amount' => 780000,
                'rate' => 6.3,
                'amount' => 49140,
                'display_order' => 90,
            ]),
            new PayslipItem([
                'name' => '[DÉMO] Impôt sur salaire',
                'type' => 'tax',
                'base_amount' => 780000,
                'rate' => 5,
                'amount' => 39000,
                'display_order' => 95,
            ]),
        ]);
        $employerContributions = collect([
            new PayslipItem([
                'name' => '[DÉMO] Cotisation CNPS patronale',
                'type' => 'employer_contribution',
                'base_amount' => 780000,
                'rate' => 7.7,
                'amount' => 60060,
                'display_order' => 101,
            ]),
            new PayslipItem([
                'name' => '[DÉMO] Accidents du travail',
                'type' => 'employer_contribution',
                'base_amount' => 780000,
                'rate' => 2,
                'amount' => 15600,
                'display_order' => 102,
            ]),
        ]);
        $payslip->setRelation('items', collect([$item])->concat($deductions)->concat($employerContributions));

        $employee = new Employee([
            'first_name' => 'Moussa',
            'last_name' => 'Traoré',
            'matricule' => 'DEMO-3-EMP-002',
            'hire_date' => Carbon::parse('2026-04-07'),
            'marital_status' => 'single',
            'cnps_number' => 'DEMO-3-CNPS-002',
            'professional_category' => 'Employé',
            'payment_method' => 'bank',
            'dependents_count' => 0,
        ]);
        $employee->setRelation('position', (object) ['name' => '[DÉMO] Comptable']);
        $employee->setRelation('department', (object) ['name' => '[DÉMO] Comptabilité']);

        return view('payroll.payslip-pdf', [
            'company' => (object) [
                'name' => '[CHARGE TEST] F3RALKRU',
                'short_name' => 'CHARGE TEST',
                'currency' => 'XOF',
                'address' => null,
                'phone' => null,
                'email' => null,
                'rccm' => null,
                'ncc' => null,
                'tax_id' => null,
                'social_id' => null,
            ],
            'brandLogo' => null,
            'employee' => $employee,
            'payRun' => (object) [
                'period_start' => '2026-12-01',
                'period_end' => '2026-12-31',
                'payment_date' => '2026-12-31',
            ],
            'contract' => (object) [
                'contractType' => (object) ['name' => 'CDI'],
                'working_hours_per_week' => 40,
                'salaire_categoriel' => $categorySalary,
                'sursalaire' => $sursalaire,
            ],
            'seniority' => ['years' => 0, 'months' => 8],
            'taxParts' => 1.0,
            'overtimeHours' => 0,
            'leaveAccrualRate' => 2.5,
            'leaveAccrued' => 22.5,
            'leaveRemaining' => 22.5,
            'leaveTakenThisYear' => 0,
            'payslip' => $payslip,
        ])->render();
    }
}
