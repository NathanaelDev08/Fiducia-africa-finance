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
    public function test_demo_transport_is_listed_once_and_leave_days_use_readable_decimals(): void
    {
        $html = $this->renderPayslip('custom', '[DÉMO] Prime de transport', 60000, null);

        $this->assertSame(1, substr_count($html, 'Salaire de base'));
        $this->assertStringContainsString('[DÉMO] Prime de transport', $html);
        $this->assertStringContainsString('780 000', $html);
        $this->assertStringContainsString('707 850 FCFA', $html);
        $this->assertStringContainsString('2,5 j', $html);
        $this->assertStringContainsString('0 jour', $html);
        $this->assertStringNotContainsString('2,500', $html);
    }

    public function test_base_salary_pay_item_does_not_duplicate_the_salary_row(): void
    {
        $html = $this->renderPayslip('base_salary', 'Salaire de base', 720000, 100);

        $this->assertSame(1, substr_count($html, 'Salaire de base'));
    }

    private function renderPayslip(string $baseType, string $itemName, float $amount, ?float $rate): string
    {
        $item = new PayslipItem([
            'name' => $itemName,
            'type' => 'earning',
            'base_amount' => $amount,
            'rate' => $rate,
            'amount' => $amount,
            'is_earning' => true,
            'display_order' => 1,
        ]);
        $item->setRelation('payItem', new PayItem(['base_type' => $baseType]));

        $payslip = new Payslip([
            'base_salary' => 720000,
            'gross_salary' => 780000,
            'total_deductions' => 72150,
            'employer_contributions' => 75660,
            'net_salary' => 707850,
        ]);
        $payslip->setRelation('items', collect([$item]));

        $employee = new Employee([
            'first_name' => 'Moussa',
            'last_name' => 'Traoré',
            'matricule' => 'DEMO-3-EMP-002',
            'hire_date' => Carbon::parse('2026-04-07'),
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
                'rccm' => null,
                'ncc' => null,
                'social_id' => null,
            ],
            'employee' => $employee,
            'payRun' => (object) [
                'period_start' => '2026-12-01',
                'period_end' => '2026-12-31',
                'payment_date' => '2026-12-31',
            ],
            'contract' => (object) [
                'contractType' => (object) ['name' => 'CDI'],
                'working_hours_per_week' => 40,
            ],
            'seniority' => ['years' => 0, 'months' => 8],
            'monthlyHours' => 173.333,
            'overtimeHours' => 0,
            'leaveAccrualRate' => 2.5,
            'leaveRemaining' => 22.5,
            'leaveTakenThisYear' => 0,
            'cumulPeriode' => [
                'brut' => 780000,
                'net_imposable' => 746850,
                'charges_sal' => 72150,
                'charges_pat' => 75660,
                'heures' => 173.333,
                'hs' => 0,
            ],
            'cumulAnnee' => [
                'brut' => 780000,
                'net_imposable' => 746850,
                'charges_sal' => 72150,
                'charges_pat' => 75660,
                'heures' => 173.333,
                'hs' => 0,
            ],
            'payslip' => $payslip,
        ])->render();
    }
}
