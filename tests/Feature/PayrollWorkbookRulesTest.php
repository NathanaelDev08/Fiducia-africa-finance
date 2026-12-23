<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\SystemModule;
use App\Models\User;
use App\Modules\Accounting\Database\Seeders\SyscohadaChartSeeder;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Hr\Models\ContractType;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\EmployeeContract;
use App\Modules\Payroll\Database\Seeders\PayrollBaseSeeder;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayItemRate;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\Payslip;
use App\Modules\Payroll\Models\SocialContribution;
use App\Modules\Payroll\Services\PayrollAccountingService;
use App\Modules\Payroll\Services\PayrollEngine;
use App\Modules\Payroll\Services\PayrollPreflightService;
use App\Modules\Payroll\Services\PayrollRulesService;
use App\Modules\Payroll\Services\PayslipPdfData;
use App\Modules\Tax\Services\ItsDeclarationPdfData;
use App\Policies\PayrollPolicy;
use App\Services\TenantCompanyAccessService;
use App\Support\TenantAccessContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class PayrollWorkbookRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_payroll_engine_uses_workbook_rates_and_saves_the_rules_snapshot(): void
    {
        [$company, $employee, $payRun] = $this->createPayrollFixture();

        app(PayrollEngine::class)->calculatePayRun($payRun);

        $payslip = $payRun->fresh()->payslips()->with('items.payItem')->firstOrFail();
        $this->assertSame(300000.0, (float) $payslip->gross_salary);
        $this->assertSame(300000.0, (float) $payslip->taxable_income);
        $this->assertSame(63000.0, (float) $payslip->income_tax);
        $this->assertSame(81900.0, (float) $payslip->total_deductions);
        $this->assertSame(218100.0, (float) $payslip->net_salary);
        $this->assertSame(
            18900.0,
            (float) $payslip->items->first(fn ($item) => $item->payItem->code === 'CNPS_RET_SAL')->amount
        );
        $this->assertSame('calculated', $payRun->fresh()->status);
        $this->assertSame(
            'PARAMETRE DE GESTION.xlsx — Feuil1',
            $payRun->fresh()->payroll_rules_snapshot['source']
        );
    }

    public function test_cnps_employee_retirement_uses_taxable_gross_as_its_calculation_base(): void
    {
        [$company, , $payRun] = $this->createPayrollFixture();
        $allowance = PayItem::create([
            'company_id' => $company->id,
            'code' => 'NON_TAXABLE_CONTRIBUTION',
            'name' => 'Prime non imposable soumise à cotisation',
            'type' => 'earning',
            'calculation_method' => 'fixed',
            'is_taxable' => false,
            'is_subject_to_contributions' => true,
            'is_visible_on_payslip' => true,
            'is_active' => true,
        ]);
        PayItemRate::create([
            'pay_item_id' => $allowance->id,
            'fixed_amount' => 100000,
            'effective_from' => '2026-12-01',
            'is_active' => true,
        ]);

        app(PayrollEngine::class)->calculatePayRun($payRun);

        $items = $payRun->fresh()->payslips()->firstOrFail()->items()->with('payItem')->get();
        $employeeRetirement = $items->first(fn ($item) => $item->payItem->code === 'CNPS_RET_SAL');
        $employerRetirement = $items->first(fn ($item) => $item->payItem->code === 'CNPS_RET_PAT');

        $this->assertSame(300000.0, (float) $employeeRetirement->base_amount);
        $this->assertSame(18900.0, (float) $employeeRetirement->amount);
        $this->assertSame(400000.0, (float) $employerRetirement->base_amount);
    }

    public function test_payroll_base_seeder_uses_the_salaried_cnps_retirement_rate_of_6_3_percent(): void
    {
        $this->seed(PayrollBaseSeeder::class);

        $rate = SocialContribution::query()
            ->where('code', 'CNPS_RET')
            ->firstOrFail()
            ->getActiveRateForDate(now()->toDateString());

        $this->assertSame(6.3, (float) $rate->employee_rate);
    }

    public function test_cnps_migration_corrects_existing_rate_and_company_payroll_rules(): void
    {
        [$company] = $this->createPayrollFixture();
        $contributionId = DB::table('social_contributions')->insertGetId([
            'code' => 'CNPS_RET',
            'name' => 'CNPS - Retraite',
            'organism' => 'CNPS',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('social_contribution_rates')->insert([
            'social_contribution_id' => $contributionId,
            'employee_rate' => 4.8,
            'employer_rate' => 7.7,
            'ceiling' => 500000,
            'effective_from' => '2020-01-01',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $rules = config('ivorian_payroll');
        $rules['cnps']['employee_retirement_rate'] = 4.8;
        DB::table('settings')->insert([
            'company_id' => $company->id,
            'key' => 'payroll_rules',
            'value' => json_encode($rules, JSON_THROW_ON_ERROR),
            'group' => 'payroll',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require base_path('app/Modules/Payroll/Database/Migrations/2026_12_10_000004_correct_cnps_employee_retirement_rate.php');
        $migration->up();

        $this->assertDatabaseHas('social_contribution_rates', [
            'social_contribution_id' => $contributionId,
            'employee_rate' => 6.3,
        ]);
        $savedRules = json_decode(
            DB::table('settings')->where('company_id', $company->id)->where('key', 'payroll_rules')->value('value'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $this->assertSame(6.3, (float) $savedRules['cnps']['employee_retirement_rate']);
    }

    public function test_demo_populator_uses_6_3_percent_for_employee_cnps(): void
    {
        $company = Company::create([
            'name' => '[CHARGE TEST] Cotisation CNPS',
            'slug' => 'charge-test-cotisation-cnps',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $this->seed(SyscohadaChartSeeder::class);
        ContractType::create(['name' => 'CDI Test', 'code' => 'CDI']);

        $populateDemoData = function () use ($company): void {
            $output = new BufferedOutput;
            $exitCode = Artisan::call('demo-data:populate', [
                '--company' => $company->id,
                '--confirm' => "POPULATE_DEMO_{$company->id}",
            ], $output);
            $this->assertSame(0, $exitCode, $output->fetch());
        };
        $populateDemoData();
        DB::table('social_contribution_rates')
            ->whereIn('social_contribution_id', function ($query) use ($company) {
                $query->select('id')
                    ->from('social_contributions')
                    ->where('code', "DEMO-{$company->id}-CNPS");
            })
            ->update(['employee_rate' => 4.25]);
        $populateDemoData();

        $contribution = DB::table('social_contribution_rates')
            ->join('social_contributions', 'social_contributions.id', '=', 'social_contribution_rates.social_contribution_id')
            ->where('social_contributions.code', "DEMO-{$company->id}-CNPS")
            ->first();

        $this->assertNotNull($contribution);
        $this->assertSame(6.3, (float) $contribution->employee_rate);
        $this->assertSame(7.7, (float) $contribution->employer_rate);
        $this->assertSame(1200000.0, (float) $contribution->ceiling);

        $employeeCnps = DB::table('payslip_items')
            ->join('pay_items', 'pay_items.id', '=', 'payslip_items.pay_item_id')
            ->join('payslips', 'payslips.id', '=', 'payslip_items.payslip_id')
            ->where('payslips.company_id', $company->id)
            ->where('payslips.gross_salary', 780000)
            ->where('pay_items.code', "DEMO-{$company->id}-PAY-CNPS-EMP")
            ->first();

        $this->assertNotNull($employeeCnps);
        $this->assertSame(6.3, (float) $employeeCnps->rate);
        $this->assertSame(780000.0, (float) $employeeCnps->base_amount);
        $this->assertSame(49140.0, (float) $employeeCnps->amount);
    }

    public function test_demo_cnps_rate_migration_updates_only_the_demo_contribution(): void
    {
        $demoContributionId = DB::table('social_contributions')->insertGetId([
            'code' => 'DEMO-3-CNPS',
            'name' => '[DÉMO] Cotisation sociale',
            'organism' => 'CNPS',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherContributionId = DB::table('social_contributions')->insertGetId([
            'code' => 'CNPS_RET',
            'name' => 'CNPS - Retraite',
            'organism' => 'CNPS',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        foreach ([$demoContributionId, $otherContributionId] as $contributionId) {
            DB::table('social_contribution_rates')->insert([
                'social_contribution_id' => $contributionId,
                'employee_rate' => 4.25,
                'employer_rate' => 7.7,
                'ceiling' => 1200000,
                'effective_from' => '2026-01-01',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $migration = require base_path('app/Modules/Payroll/Database/Migrations/2026_12_10_000005_correct_demo_cnps_employee_rate.php');
        $migration->up();

        $this->assertDatabaseHas('social_contribution_rates', [
            'social_contribution_id' => $demoContributionId,
            'employee_rate' => 6.3,
            'employer_rate' => 7.7,
            'ceiling' => 1200000,
        ]);
        $this->assertDatabaseHas('social_contribution_rates', [
            'social_contribution_id' => $otherContributionId,
            'employee_rate' => 4.25,
            'employer_rate' => 7.7,
            'ceiling' => 1200000,
        ]);
    }

    public function test_payroll_displays_cmu_shares_and_ricf_without_changing_the_net_its(): void
    {
        [$company, $employee, $payRun] = $this->createPayrollFixture();
        $employee->update(['dependents_count' => 2]);
        $employee->contracts()->firstOrFail()->update(['has_cmu' => true]);

        app(PayrollEngine::class)->calculatePayRun($payRun);

        $payslip = $payRun->fresh()->payslips()->with('items.payItem')->firstOrFail();
        $items = $payslip->items->keyBy(fn ($item) => $item->payItem->code);

        $this->assertSame(500.0, (float) $items['CMU_SAL']->amount);
        $this->assertSame(500.0, (float) $items['CMU_PAT']->amount);
        $this->assertSame('employee_contribution', $items['CMU_SAL']->type);
        $this->assertSame('employer_contribution', $items['CMU_PAT']->type);
        $this->assertStringContainsString('50 %', $items['CMU_SAL']->name);
        $this->assertStringContainsString('50 %', $items['CMU_PAT']->name);
        $this->assertSame(11000.0, (float) $items['RICF']->amount);
        $this->assertSame('tax_credit', $items['RICF']->type);
        $this->assertSame(21.0, (float) $items['ITS']->rate);
        $this->assertSame(52000.0, (float) $items['ITS']->amount);
        $this->assertSame(52000.0, (float) $payslip->income_tax);
        $this->assertSame(71400.0, (float) $payslip->total_deductions);
        $this->assertSame(228600.0, (float) $payslip->net_salary);

        $payslipHtml = view('payroll.payslip-pdf', app(PayslipPdfData::class)->build($payslip))->render();
        $this->assertStringContainsString('RICF — réduction de l’impôt pour charges de famille', $payslipHtml);
        $this->assertStringContainsString('CMU — part salariale (50 %)', $payslipHtml);
        $this->assertStringContainsString('CMU — part patronale (50 %)', $payslipHtml);
        $this->assertStringContainsString('21,00%', $payslipHtml);
        $this->assertStringContainsString('63 000', $payslipHtml);
        $this->assertStringContainsString('-11 000', $payslipHtml);
        $this->assertStringContainsString('71 400', $payslipHtml);

        $itsData = app(ItsDeclarationPdfData::class)->build($company, 2026, 12);
        $this->assertSame(63000.0, $itsData['itsFields']['gross_income_tax']);
        $this->assertSame(11000.0, $itsData['itsFields']['family_tax_reduction']);
        $this->assertSame(52000.0, $itsData['itsFields']['net_income_tax']);
    }

    public function test_payslip_pdf_does_not_duplicate_stored_salary_split_lines(): void
    {
        [, $employee, $payRun] = $this->createPayrollFixture();
        $employee->contracts()->firstOrFail()->update([
            'salaire_categoriel' => 240000,
            'sursalaire' => 60000,
        ]);

        app(PayrollEngine::class)->calculatePayRun($payRun);

        $payslip = $payRun->fresh()->payslips()->with('items.payItem')->firstOrFail();
        $html = view('payroll.payslip-pdf', app(PayslipPdfData::class)->build($payslip))->render();

        $this->assertSame(1, substr_count($html, 'Salaire catégoriel'));
        $this->assertSame(1, substr_count($html, 'Sursalaire'));
    }

    public function test_payroll_rules_load_config_file_when_laravel_cache_has_no_entry(): void
    {
        config(['ivorian_payroll' => null]);

        $rules = app(PayrollRulesService::class)->defaults();

        $this->assertSame('PARAMETRE DE GESTION.xlsx — Feuil1', $rules['source']);
        $this->assertTrue($rules['provisional']);
    }

    public function test_accounting_uses_configured_syscohada_roles_and_posts_a_balanced_entry(): void
    {
        [$company, , $payRun] = $this->createPayrollFixture();
        app(PayrollEngine::class)->calculatePayRun($payRun);
        $payRun->update(['status' => 'validated']);

        $rules = app(PayrollRulesService::class)->forCompany($company);
        $chart = ChartAccount::create([
            'company_id' => $company->id,
            'name' => 'SYSCOHADA',
            'slug' => 'syscohada-payroll-test',
            'standard' => 'SYSCOHADA',
            'is_default' => true,
            'is_active' => true,
        ]);
        foreach (array_unique($rules['accounting']) as $number) {
            Account::create([
                'company_id' => $company->id,
                'chart_account_id' => $chart->id,
                'number' => $number,
                'name' => "Compte {$number}",
                'class_number' => (int) substr($number, 0, 1),
                'type' => 'expense',
                'is_active' => true,
            ]);
        }
        Journal::create([
            'company_id' => $company->id,
            'code' => 'PA',
            'name' => 'Paie',
            'type' => 'payroll',
            'is_active' => true,
        ]);

        $entry = app(PayrollAccountingService::class)->postPayRunToAccounting($payRun->fresh());

        $this->assertSame('posted', $entry->status);
        $this->assertSame((float) $entry->total_debit, (float) $entry->total_credit);
        $this->assertGreaterThan(0, (float) $entry->total_debit);
        $this->assertSame('posted', $payRun->fresh()->status);
        $this->assertSame($entry->id, $payRun->fresh()->accounting_entry_id);

        $user = User::create([
            'name' => 'Payroll Admin',
            'email' => 'payroll-admin@example.test',
            'password' => bcrypt('password'),
        ]);
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        $user->assignRole('super-admin');
        $user->companies()->attach($company->id, ['role' => 'admin-company', 'is_active' => true]);
        $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->post(route('payroll.payments.store', $payRun), [
                'liability_code' => 'NET_SALARIES',
                'payment_method' => 'bank',
                'amount' => 100000,
                'paid_on' => '2027-01-05',
                'payment_reference' => 'VIR-001',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payroll_payments', [
            'company_id' => $company->id,
            'pay_run_id' => $payRun->id,
            'liability_code' => 'NET_SALARIES',
            'amount' => 100000,
        ]);
        $payment = \App\Modules\Payroll\Models\PayrollPayment::where('pay_run_id', $payRun->id)->firstOrFail();
        $this->assertNotNull($payment->journal_entry_id);
        $this->assertSame(
            (float) $payment->journalEntry->total_debit,
            (float) $payment->journalEntry->total_credit
        );

        $this->post(route('payroll.payments.store', $payRun), [
            'liability_code' => 'NET_SALARIES',
            'payment_method' => 'bank',
            'amount' => 118101,
            'paid_on' => '2027-01-06',
        ])->assertSessionHasErrors(['amount']);
    }

    public function test_payroll_preflight_blocks_runs_without_bulletins(): void
    {
        [, , $payRun] = $this->createPayrollFixture();

        $result = app(PayrollPreflightService::class)->inspect($payRun);

        $this->assertFalse($result['can_validate']);
        $this->assertSame('no_payslips', $result['issues'][0]['code']);
    }

    public function test_accounting_rejects_a_calculated_run_that_has_not_been_approved(): void
    {
        [, , $payRun] = $this->createPayrollFixture();
        app(PayrollEngine::class)->calculatePayRun($payRun);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('validée');
        app(PayrollAccountingService::class)->postPayRunToAccounting($payRun->fresh());
    }

    public function test_payroll_entry_approval_and_posting_permissions_are_separate(): void
    {
        [$company, , $payRun] = $this->createPayrollFixture();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $policy = app(PayrollPolicy::class);

        $manager = $this->payrollUser($company, 'payroll-manager', 'manager');
        $approver = $this->payrollUser($company, 'payroll-approver', 'approver');
        $accountant = $this->payrollUser($company, 'accountant', 'accountant');

        $this->assertTrue($policy->calculate($manager, $payRun));
        $this->assertFalse($policy->validate($manager, $payRun));
        $this->assertFalse($policy->post($manager, $payRun));
        $this->assertFalse($policy->calculate($approver, $payRun));
        $this->assertTrue($policy->validate($approver, $payRun));
        $this->assertTrue($policy->post($accountant, $payRun));
        $this->assertFalse($policy->validate($accountant, $payRun));
    }

    public function test_cabinet_mandate_with_payroll_edit_access_can_calculate_a_pay_run(): void
    {
        [$company, , $payRun] = $this->createPayrollFixture();
        $user = User::factory()->create();
        $access = \Mockery::mock(TenantCompanyAccessService::class);
        $access->shouldReceive('resolveAccess')
            ->once()
            ->with($user, $payRun->company_id)
            ->andReturn(new TenantAccessContext($company, 'cabinet_mandate', 'accountant', [
                'modules' => ['payroll' => ['can_edit' => true]],
            ]));
        $this->app->instance(TenantCompanyAccessService::class, $access);

        $this->assertTrue(app(PayrollPolicy::class)->calculate($user, $payRun));
    }

    public function test_payslip_routes_enforce_view_and_delete_permissions(): void
    {
        [$company, $employee, $payRun] = $this->createPayrollFixture();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $approver = $this->payrollUser($company, 'payroll-approver', 'approver-payslip');
        $module = SystemModule::firstOrCreate(
            ['code' => 'payroll'],
            ['name' => 'Paie', 'is_active' => true],
        );
        $approver->modules()->attach($module->id, [
            'can_view' => true,
            'can_create' => false,
            'can_edit' => false,
            'can_delete' => false,
        ]);
        $payslip = Payslip::create([
            'company_id' => $company->id,
            'pay_run_id' => $payRun->id,
            'employee_id' => $employee->id,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'base_salary' => 300000,
            'gross_salary' => 300000,
            'total_earnings' => 300000,
            'total_deductions' => 0,
            'net_salary' => 300000,
            'employer_contributions' => 0,
            'taxable_income' => 300000,
            'income_tax' => 0,
        ]);

        $systemAdmin = User::create([
            'name' => 'System Admin',
            'email' => 'system-admin-payslip@example.test',
            'password' => 'password',
        ]);
        $systemAdmin->assignRole('super-admin');

        $downloadResponse = $this->actingAs($systemAdmin)
            ->withSession(['active_company_id' => $company->id])
            ->get(route('payroll.payslip.pdf', $payslip))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('attachment;', $downloadResponse->headers->get('content-disposition'));

        $viewResponse = $this->get(route('payroll.payslip.view', $payslip))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('inline;', $viewResponse->headers->get('content-disposition'));

        $this->actingAs($approver)
            ->withSession(['active_company_id' => $company->id])
            ->get(route('payroll.payslip.pdf', $payslip))
            ->assertForbidden();

        $this->delete(route('payroll.payslip.destroy', $payslip))->assertForbidden();
        $this->assertDatabaseHas('payslips', ['id' => $payslip->id]);

        $manager = $this->payrollUser($company, 'payroll-manager', 'manager-delete');
        $this->assertTrue(app(PayrollPolicy::class)->deletePayslip($manager, $payslip));
    }

    public function test_contract_form_saves_and_updates_the_agreed_net_salary(): void
    {
        [$company, $employee] = $this->createPayrollFixture();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $systemAdmin = User::create([
            'name' => 'System Admin',
            'email' => 'system-admin-contract@example.test',
            'password' => 'password',
        ]);
        $systemAdmin->assignRole('super-admin');

        $this->actingAs($systemAdmin)
            ->withSession(['active_company_id' => $company->id])
            ->post(route('hr.contracts.store'), [
                'employee_id' => $employee->id,
                'contract_type_id' => ContractType::query()->value('id'),
                'first_name' => $employee->first_name,
                'last_name' => $employee->last_name,
                'start_date' => '2026-12-01',
                'base_salary' => 300000,
                'net_salary' => 245000,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $contract = EmployeeContract::query()->where('employee_id', $employee->id)->latest('id')->firstOrFail();
        $this->assertSame(245000.0, (float) $contract->net_salary);

        $this->put(route('hr.contracts.update', $contract), [
            'first_name' => $employee->first_name,
            'last_name' => $employee->last_name,
            'start_date' => '2026-12-01',
            'base_salary' => 300000,
            'net_salary' => 250000,
        ])->assertSessionHasNoErrors();

        $this->assertSame(250000.0, (float) $contract->fresh()->net_salary);
    }

    private function payrollUser(Company $company, string $role, string $suffix): User
    {
        $user = User::create([
            'name' => ucfirst($suffix),
            'email' => "payroll-{$suffix}@example.test",
            'password' => 'password',
        ]);
        $user->assignRole($role);
        $user->companies()->attach($company->id, ['role' => $role, 'is_active' => true]);

        return $user;
    }

    public function test_period_accepts_overtime_variables_with_quantity_only(): void
    {
        [$company, $employee, $payRun] = $this->createPayrollFixture();
        $user = User::create([
            'name' => 'Payroll Admin',
            'email' => 'payroll-admin@example.test',
            'password' => bcrypt('password'),
        ]);
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        $user->assignRole('super-admin');
        $user->companies()->attach($company->id, ['role' => 'admin-company', 'is_active' => true]);
        $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->get(route('payroll.show', $payRun))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Payroll/Show', false)
                ->has('payrollReport.paymentReconciliation')
                ->where('payrollReport.rules.provisional', true)
            );
        $payItem = PayItem::query()->whereNull('company_id')->where('code', 'HEURES_SUP_T1')->firstOrFail();

        $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->post(route('payroll.variables.store', $payRun), [
                'employee_id' => $employee->id,
                'pay_item_id' => $payItem->id,
                'quantity' => 2,
                'effective_date' => '2026-12-15',
                'description' => 'Heures du mois',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payroll_variables', [
            'company_id' => $company->id,
            'employee_id' => $employee->id,
            'pay_run_id' => $payRun->id,
            'pay_item_id' => $payItem->id,
            'amount' => 0,
            'quantity' => 2,
        ]);

        app(PayrollEngine::class)->calculatePayRun($payRun->fresh());
        $overtimeItem = $payRun->fresh()->payslips()->firstOrFail()->items()
            ->whereHas('payItem', fn ($query) => $query->where('code', 'HEURES_SUP_T1'))
            ->firstOrFail();
        $this->assertSame(3981.0, (float) $overtimeItem->amount);

        $payslip = $payRun->fresh()->payslips()->with('items.payItem')->firstOrFail();
        $pdfData = app(PayslipPdfData::class)->build($payslip);
        $this->assertSame(2.0, $pdfData['overtimeHours']);
        $this->assertStringContainsString(
            '2 h',
            view('payroll.payslip-pdf', $pdfData)->render()
        );
    }

    public function test_non_ivoirian_employee_uses_the_configured_expatriate_rate(): void
    {
        [, $employee, $payRun] = $this->createPayrollFixture();
        $employee->update(['nationality' => 'Ghanaian']);

        app(PayrollEngine::class)->calculatePayRun($payRun);

        $employerContribution = $payRun->fresh()->payslips()->firstOrFail()->items()
            ->whereHas('payItem', fn ($query) => $query->where('code', 'CONTRIBUTION_EMPLOYEUR'))
            ->firstOrFail();
        $this->assertSame(12.0, (float) $employerContribution->rate);
    }

    private function createPayrollFixture(): array
    {
        $company = Company::create([
            'name' => 'Entreprise Paie Test',
            'slug' => 'entreprise-paie-test',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $employee = Employee::create([
            'company_id' => $company->id,
            'matricule' => 'EMP-TEST-1',
            'first_name' => 'Awa',
            'last_name' => 'Test',
            'hire_date' => '2025-01-01',
            'status' => 'active',
            'marital_status' => 'single',
        ]);
        $contractType = ContractType::create(['name' => 'CDI Test', 'code' => 'CDI']);
        EmployeeContract::create([
            'company_id' => $company->id,
            'employee_id' => $employee->id,
            'contract_type_id' => $contractType->id,
            'start_date' => '2025-01-01',
            'base_salary' => 300000,
            'has_cnps' => true,
            'has_cmu' => false,
            'status' => 'active',
        ]);
        $payRun = PayRun::create([
            'company_id' => $company->id,
            'name' => 'Paie Décembre 2026',
            'reference' => 'PAIE-2026-12',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'status' => 'draft',
        ]);

        return [$company, $employee, $payRun];
    }
}
