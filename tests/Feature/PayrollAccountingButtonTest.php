<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalItem;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\PayrollPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PayrollAccountingButtonTest extends TestCase
{
    use RefreshDatabase;

    public function test_payroll_index_and_show_expose_od_and_payment_journal_entry_links(): void
    {
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);

        $company = Company::create([
            'name' => 'Entreprise Paie OD',
            'slug' => 'entreprise-paie-od',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $otherCompany = Company::create([
            'name' => 'Autre Entreprise',
            'slug' => 'autre-entreprise-paie-od',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole('super-admin');
        $user->companies()->attach($company->id, ['role' => 'admin-company', 'is_active' => true]);

        $journal = Journal::create([
            'company_id' => $company->id,
            'code' => 'OD',
            'name' => 'Opérations diverses',
            'type' => 'payroll',
            'is_active' => true,
        ]);
        $chart = ChartAccount::create([
            'company_id' => $company->id,
            'name' => 'Plan SYSCOHADA',
            'slug' => 'syscohada-od-test',
            'standard' => 'SYSCOHADA',
            'is_active' => true,
        ]);
        $debitAccount = Account::create([
            'company_id' => $company->id,
            'chart_account_id' => $chart->id,
            'number' => '661100',
            'name' => 'Appointements et salaires',
            'class_number' => 6,
            'type' => 'expense',
            'is_active' => true,
        ]);
        $creditAccount = Account::create([
            'company_id' => $company->id,
            'chart_account_id' => $chart->id,
            'number' => '422000',
            'name' => 'Rémunérations dues',
            'class_number' => 4,
            'type' => 'liability',
            'is_active' => true,
        ]);

        $entry = JournalEntry::create([
            'company_id' => $company->id,
            'journal_id' => $journal->id,
            'entry_date' => '2026-12-31',
            'reference' => 'OD-2026-0001',
            'description' => 'Paie Décembre 2026',
            'status' => 'posted',
            'total_debit' => 500000,
            'total_credit' => 500000,
        ]);
        JournalItem::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $debitAccount->id,
            'debit' => 500000,
            'credit' => 0,
            'description' => 'Salaires bruts',
        ]);
        JournalItem::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $creditAccount->id,
            'debit' => 0,
            'credit' => 500000,
            'description' => 'Net à payer',
        ]);

        $payRun = PayRun::create([
            'company_id' => $company->id,
            'name' => 'Paie Décembre 2026',
            'reference' => 'PAIE-202612',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'status' => 'posted',
            'accounting_entry_id' => $entry->id,
        ]);

        $paymentEntry = JournalEntry::create([
            'company_id' => $company->id,
            'journal_id' => $journal->id,
            'entry_date' => '2026-12-31',
            'reference' => 'OD-2026-0002',
            'description' => 'Règlement salaires',
            'status' => 'posted',
            'total_debit' => 500000,
            'total_credit' => 500000,
        ]);

        PayrollPayment::create([
            'company_id' => $company->id,
            'pay_run_id' => $payRun->id,
            'liability_code' => 'NET_SALARIES',
            'amount' => 500000,
            'paid_on' => '2026-12-31',
            'payment_method' => 'bank',
            'journal_entry_id' => $paymentEntry->id,
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->get(route('payroll.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Payroll/Index')
                ->where('payRuns.0.accounting_entry.id', $entry->id)
                ->where('payRuns.0.accounting_entry.reference', 'OD-2026-0001'));

        $this->get(route('payroll.show', ['payRun' => $payRun->id, 'tab' => 'comptabilite']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Payroll/Show')
                ->where('initialTab', 'comptabilite')
                ->where('payRun.accounting_entry.id', $entry->id)
                ->where('payRun.accounting_entry.journal_code', 'OD')
                ->where('payRun.accounting_entry.reference', 'OD-2026-0001')
                ->where('payrollReport.payments.0.journal_entry_id', $paymentEntry->id)
                ->where('payrollReport.payments.0.journal_reference', 'OD-2026-0002'));

        // Isolation inter-entreprises : un autre tenant ne peut pas ouvrir cette période de paie.
        $otherUser = User::factory()->create(['email_verified_at' => now()]);
        $otherUser->companies()->attach($otherCompany->id, ['role' => 'admin-company', 'is_active' => true]);

        $this->actingAs($otherUser)
            ->withSession(['active_company_id' => $otherCompany->id])
            ->get(route('payroll.show', $payRun->id))
            ->assertForbidden();
    }

    public function test_users_with_payroll_module_access_can_view_and_edit_users_can_post(): void
    {
        $company = Company::create([
            'name' => 'Société Accès Paie',
            'slug' => 'societe-acces-paie',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $otherCompany = Company::create([
            'name' => 'Autre Société Paie',
            'slug' => 'autre-societe-paie',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $module = \App\Models\SystemModule::firstOrCreate(
            ['code' => 'payroll'],
            ['name' => 'Paie', 'is_active' => true],
        );
        $payRun = PayRun::create([
            'company_id' => $company->id,
            'name' => 'Paie Janvier 2027',
            'reference' => 'PAIE-202701',
            'period_start' => '2027-01-01',
            'period_end' => '2027-01-31',
            'status' => 'validated',
        ]);

        $editor = User::factory()->create(['email_verified_at' => now()]);
        $editor->companies()->attach($company->id, ['role' => 'employee', 'is_active' => true]);
        $editor->modules()->attach($module->id, ['can_view' => true, 'can_edit' => true, 'can_create' => false, 'can_delete' => false]);

        $viewer = User::factory()->create(['email_verified_at' => now()]);
        $viewer->companies()->attach($company->id, ['role' => 'employee', 'is_active' => true]);
        $viewer->modules()->attach($module->id, ['can_view' => true, 'can_edit' => false, 'can_create' => false, 'can_delete' => false]);

        $outsider = User::factory()->create(['email_verified_at' => now()]);
        $outsider->companies()->attach($otherCompany->id, ['role' => 'admin-company', 'is_active' => true]);
        $outsider->modules()->attach($module->id, ['can_view' => true, 'can_edit' => true, 'can_create' => true, 'can_delete' => true]);

        $policy = app(\App\Policies\PayrollPolicy::class);

        $this->assertTrue($policy->view($editor, $payRun));
        $this->assertTrue($policy->post($editor, $payRun));

        $this->assertTrue($policy->view($viewer, $payRun));
        $this->assertFalse($policy->post($viewer, $payRun));

        $this->assertFalse($policy->view($outsider, $payRun));
        $this->assertFalse($policy->post($outsider, $payRun));

        // Vérifie aussi la prop Inertia permissions.post sur /paie/{id}
        $this->actingAs($editor)
            ->withSession(['active_company_id' => $company->id])
            ->get(route('payroll.show', $payRun->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Payroll/Show')
                ->where('permissions.post', true));

        $this->actingAs($viewer)
            ->withSession(['active_company_id' => $company->id])
            ->get(route('payroll.show', $payRun->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Payroll/Show')
                ->where('permissions.post', false));
    }

    public function test_super_admin_and_mandated_cabinet_can_validate_post_and_lock_payroll(): void
    {
        Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);

        $company = Company::create([
            'name' => 'Société Mandatée Paie',
            'slug' => 'societe-mandatee-paie',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $cabinet = \App\Models\Cabinet::create([
            'name' => 'Cabinet Fiducia Test',
            'status' => 'active',
        ]);
        $company->forceFill([
            'cabinet_id' => $cabinet->id,
            'management_mode' => 'CABINET_MANAGED',
        ])->save();
        \Illuminate\Support\Facades\DB::table('cabinet_company_access')->insert([
            'cabinet_id' => $cabinet->id,
            'company_id' => $company->id,
            'access_level' => 'manage',
            'permissions' => json_encode(['modules' => ['payroll' => ['can_view' => true, 'can_edit' => true]]]),
            'mandate' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payRun = PayRun::create([
            'company_id' => $company->id,
            'name' => 'Paie Février 2027',
            'reference' => 'PAIE-202702',
            'period_start' => '2027-02-01',
            'period_end' => '2027-02-28',
            'status' => 'calculated',
        ]);

        $superAdmin = User::factory()->create(['email_verified_at' => now()]);
        $superAdmin->assignRole('super-admin');

        $cabinetUser = User::factory()->create(['email_verified_at' => now(), 'type' => 'CABINET']);
        $cabinetUser->cabinets()->attach($cabinet->id, [
            'role' => 'admin',
            'is_active' => true,
            'permissions' => json_encode(['modules' => ['payroll' => ['can_view' => true, 'can_edit' => true]]]),
        ]);

        $policy = app(\App\Policies\PayrollPolicy::class);

        $this->assertTrue($policy->validate($superAdmin, $payRun));
        $this->assertTrue($policy->post($superAdmin, $payRun));
        $this->assertTrue($policy->lock($superAdmin, $payRun));

        $this->assertTrue($policy->validate($cabinetUser, $payRun));
        $this->assertTrue($policy->post($cabinetUser, $payRun));
        $this->assertTrue($policy->lock($cabinetUser, $payRun));
    }

    public function test_global_search_json_works_case_insensitively_on_sqlite_and_postgres(): void
    {
        $company = Company::create([
            'name' => 'Société Recherche',
            'slug' => 'societe-recherche',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $accountingModule = \App\Models\SystemModule::firstOrCreate(
            ['code' => 'accounting'],
            ['name' => 'Comptabilité', 'is_active' => true],
        );
        $chart = ChartAccount::create([
            'company_id' => $company->id,
            'name' => 'Plan Recherche',
            'slug' => 'plan-recherche',
            'standard' => 'SYSCOHADA',
            'is_active' => true,
        ]);
        $account = Account::create([
            'company_id' => $company->id,
            'chart_account_id' => $chart->id,
            'number' => '411100',
            'name' => 'Clients Locaux',
            'class_number' => 4,
            'type' => 'asset',
            'is_active' => true,
        ]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->companies()->attach($company->id, ['role' => 'admin-company', 'is_active' => true]);
        $user->modules()->attach($accountingModule->id, ['can_view' => true, 'can_edit' => false, 'can_create' => false, 'can_delete' => false]);

        $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->getJson(route('search.json', ['q' => 'clients loc']))
            ->assertOk()
            ->assertJsonFragment([
                'group' => 'Comptes',
                'label' => '411100 · Clients Locaux',
                'link' => route('accounting.grand-livre', ['account_id' => $account->id]),
            ]);
    }
}
