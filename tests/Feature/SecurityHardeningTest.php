<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;
    private Company $companyB;
    private User $adminA;
    private User $employeeA;
    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['super-admin', 'admin-company', 'auditor', 'employee'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->companyA = Company::create([
            'name' => 'Société Alpha',
            'slug' => 'societe-alpha',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);

        $this->companyB = Company::create([
            'name' => 'Société Beta',
            'slug' => 'societe-beta',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);

        $this->adminA = User::factory()->create(['email_verified_at' => now()]);
        $this->adminA->companies()->attach($this->companyA->id, ['role' => 'admin-company', 'is_active' => true]);
        $this->adminA->assignRole('admin-company');

        $this->employeeA = User::factory()->create(['email_verified_at' => now()]);
        $this->employeeA->companies()->attach($this->companyA->id, ['role' => 'employee', 'is_active' => true]);
        $this->employeeA->assignRole('employee');

        $this->superAdmin = User::factory()->create(['email_verified_at' => now()]);
        $this->superAdmin->companies()->attach($this->companyA->id, ['role' => 'admin-company', 'is_active' => true]);
        $this->superAdmin->assignRole('super-admin');
    }

    public function test_non_admin_cannot_mutate_company_settings_or_global_contributions(): void
    {
        $this->actingAs($this->employeeA)
            ->withSession(['active_company_id' => $this->companyA->id]);

        $this->put(route('settings.company.update', $this->companyA), [
            'name' => 'Hijacked',
            'tax_regime' => 'reel_simplifie',
        ])->assertForbidden();

        $this->put(route('settings.general.update', $this->companyA), [
            'language' => 'en',
            'timezone' => 'UTC',
            'invoice_payment_days' => 15,
        ])->assertForbidden();

        $this->post(route('settings.taxes.store'), [
            'name' => 'Fake Tax',
            'code' => 'FTX',
            'type' => 'vat',
        ])->assertForbidden();

        $this->post(route('settings.crud.payitem.store'), [
            'name' => 'Fake Pay',
            'code' => 'FPY',
            'type' => 'earning',
        ])->assertForbidden();

        $this->post(route('settings.crud.journal.store'), [
            'code' => 'FK',
            'name' => 'Fake Journal',
            'type' => 'misc',
        ])->assertForbidden();

        $this->post(route('settings.crud.contribution.store'), [
            'code' => 'EVIL',
            'name' => 'Cross Tenant',
        ])->assertForbidden();

        $this->assertDatabaseMissing('social_contributions', ['code' => 'EVIL']);
    }

    public function test_company_admin_cannot_create_global_social_contribution_but_super_admin_can(): void
    {
        $this->actingAs($this->adminA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('settings.crud.contribution.store'), [
                'code' => 'ADMIN_TRY',
                'name' => 'Should Fail',
            ])
            ->assertForbidden();

        $this->actingAs($this->superAdmin)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->post(route('settings.crud.contribution.store'), [
                'code' => 'GLOBAL_OK',
                'name' => 'Cotisation Globale',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('social_contributions', ['code' => 'GLOBAL_OK']);
    }

    public function test_audit_log_is_restricted_and_scoped_to_active_company(): void
    {
        $sharedUser = User::factory()->create(['email_verified_at' => now()]);
        $sharedUser->companies()->attach($this->companyA->id, ['role' => 'admin-company', 'is_active' => true]);
        $sharedUser->companies()->attach($this->companyB->id, ['role' => 'admin-company', 'is_active' => true]);

        Activity::create([
            'log_name' => 'default',
            'description' => '=CMD|ALPHA_EVENT',
            'causer_type' => User::class,
            'causer_id' => $sharedUser->id,
            'properties' => ['company_id' => $this->companyA->id],
        ]);
        Activity::create([
            'log_name' => 'default',
            'description' => 'BETA_SECRET_EVENT',
            'causer_type' => User::class,
            'causer_id' => $sharedUser->id,
            'properties' => ['company_id' => $this->companyB->id],
        ]);
        Activity::create([
            'log_name' => 'default',
            'description' => 'SYSTEM_NULL_CAUSER_EVENT',
            'causer_type' => null,
            'causer_id' => null,
            'properties' => [],
        ]);

        // Employee cannot view or export audit logs.
        $this->actingAs($this->employeeA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->get(route('audit.index'))
            ->assertForbidden();

        $this->get(route('audit.export'))->assertForbidden();

        // Admin of Company A sees only Company A activity.
        $this->actingAs($this->adminA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->get(route('audit.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('System/Audit')
                ->has('activities', 1)
                ->where('activities.0.description', '=CMD|ALPHA_EVENT'));

        // CSV export neutralizes spreadsheet formula injection and stays company-scoped.
        $csv = $this->actingAs($this->adminA)
            ->withSession(['active_company_id' => $this->companyA->id])
            ->get(route('audit.export'))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString("'=CMD|ALPHA_EVENT", $csv);
        $this->assertStringNotContainsString('BETA_SECRET_EVENT', $csv);
        $this->assertStringNotContainsString('SYSTEM_NULL_CAUSER_EVENT', $csv);
    }

    public function test_non_admin_without_module_permissions_cannot_use_system_imports_currencies_or_unscoped_search(): void
    {
        $this->actingAs($this->employeeA)
            ->withSession(['active_company_id' => $this->companyA->id]);

        $this->get(route('currencies.index'))->assertForbidden();
        $this->get(route('import.index'))->assertForbidden();
        $this->post(route('import.employees'))->assertForbidden();
        $this->post(route('import.journal'))->assertForbidden();

        $this->getJson(route('search.json', ['q' => ['array_input']]))
            ->assertOk()
            ->assertExactJson([]);

        $this->getJson(route('search.json', ['q' => 'client']))
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_non_admin_without_sales_module_cannot_view_sales_invoice_document_or_trace(): void
    {
        $client = Client::create([
            'company_id' => $this->companyA->id,
            'code' => 'CLI-SEC-01',
            'name' => 'Client Secret',
            'is_active' => true,
        ]);
        $invoice = SalesInvoice::create([
            'company_id' => $this->companyA->id,
            'client_id' => $client->id,
            'reference' => 'FAC-SEC-01',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status' => 'validated',
            'total_ht' => 1000,
            'total_tax' => 180,
            'total_ttc' => 1180,
        ]);

        $this->actingAs($this->employeeA)
            ->withSession(['active_company_id' => $this->companyA->id]);

        $this->get(route('documents.invoice.pdf', $invoice->id))->assertForbidden();
        $this->get(route('modules.trace', ['entityType' => 'sales_invoice', 'recordId' => $invoice->id]))
            ->assertForbidden();

        $this->get(route('documents.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Documents/Index')
                ->has('documents', 0));
    }

    public function test_telemetry_view_escapes_company_fields_in_modal_script(): void
    {
        config(['telemetry.secret' => 'test-only-telemetry-secret']);

        $html = view('telemetry.insights', [
            'token' => 'test-only-telemetry-secret',
            'live' => app(\App\Services\TelemetryService::class)->collect(),
            'snapshots' => collect(),
            'activityByHour' => [],
            'topUsers' => [],
            'deviceBreakdown' => [],
            'countryBreakdown' => [],
            'dailyActive' => [],
            'funnel' => [],
            'days' => 30,
            'companies' => [[
                'id' => $this->companyA->id,
                'name' => '<img src=x onerror=alert(1)>',
                'is_blocked' => false,
                'users' => [],
                'employees' => 0,
                'invoices' => 0,
            ]],
        ])->render();

        $this->assertStringContainsString('function escHtml(value)', $html);
        $this->assertStringContainsString('escHtml(u.name)', $html);
        $this->assertStringContainsString('escHtml(co.name', $html);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $html);
    }
}
