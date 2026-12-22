<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Cabinet;
use App\Models\CabinetCompanyAccess;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TenantCompanyContextTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/_test/current-company', function (Request $request) {
            return response()->json([
                'company_id' => $request->attributes->get('company')?->id,
                'container_company_id' => app()->bound('current_company') ? app('current_company')->id : null,
                'shared_company_id' => view()->shared('currentCompany')?->id,
            ]);
        });
        Route::middleware(['web', 'auth', 'company.required'])
            ->post('/_test/tenant-scope', fn () => response()->json(['ok' => true]));
        Route::middleware(['web', 'auth', 'company.required'])
            ->get('/_test/tenant-required', fn (Request $request) => response()->json([
                'company_id' => $request->attributes->get('company')?->id,
            ]));
        Route::middleware(['web', 'auth', 'company.required', 'module:accounting'])
            ->get('/_test/cabinet-accounting', fn () => response()->json(['ok' => true]));
        Route::middleware(['web', 'auth', 'company.required', 'module:accounting'])
            ->post('/_test/cabinet-accounting', fn () => response()->json(['ok' => true]));
        Route::middleware(['web', 'auth', 'company.required', 'module:accounting'])
            ->get('/_test/company-accounting', fn () => response()->json(['ok' => true]));
        Route::middleware(['web', 'auth', 'company.required', 'module:dashboard'])
            ->get('/_test/company-dashboard', fn () => response()->json(['ok' => true]));
        Route::middleware(['web', 'auth', 'company.required'])
            ->get('/_test/company-role', fn (Request $request) => response()->json([
                'is_manager' => $request->user()->hasAnyRole(['manager']),
                'can_calculate_payroll' => $request->user()->can('payroll.calculate'),
            ]));
    }

    public function test_context_uses_only_an_active_company_membership(): void
    {
        $user = User::factory()->create();
        $inactiveMembership = $this->createCompany('inactive-membership');
        $inactiveCompany = $this->createCompany('inactive-company', false);
        $activeCompany = $this->createCompany('active-company');

        $user->companies()->attach($inactiveMembership->id, ['is_active' => false]);
        $user->companies()->attach($inactiveCompany->id, ['is_active' => true]);
        $user->companies()->attach($activeCompany->id, ['is_active' => true]);

        $this->actingAs($user)
            ->get('/_test/current-company')
            ->assertOk()
            ->assertJson(['company_id' => $activeCompany->id]);
    }

    public function test_company_context_is_cleared_when_the_next_request_is_unauthenticated(): void
    {
        $user = User::factory()->create();
        $company = $this->createCompany('current-company');
        $user->companies()->attach($company->id, ['is_active' => true]);

        $this->actingAs($user)
            ->get('/_test/current-company')
            ->assertJson([
                'company_id' => $company->id,
                'container_company_id' => $company->id,
                'shared_company_id' => $company->id,
            ]);

        auth()->logout();

        $this->get('/_test/current-company')
            ->assertJson([
                'company_id' => null,
                'container_company_id' => null,
                'shared_company_id' => null,
            ]);
    }

    public function test_stale_company_selection_ends_the_session_instead_of_switching_tenants(): void
    {
        $user = User::factory()->create();
        $authorizedCompany = $this->createCompany('authorized-company');
        $otherCompany = $this->createCompany('other-company');
        $user->companies()->attach($authorizedCompany->id, ['is_active' => true]);

        $this->actingAs($user)
            ->withSession(['active_company_id' => $otherCompany->id])
            ->get('/_test/current-company')
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_user_cannot_switch_to_an_inactive_membership(): void
    {
        $user = User::factory()->create();
        $company = $this->createCompany('inactive-membership');
        $user->companies()->attach($company->id, ['is_active' => false]);

        $this->actingAs($user)
            ->post('/companies/'.$company->id.'/switch')
            ->assertForbidden();

        $this->assertFalse(session()->has('active_company_id'));
    }

    public function test_super_admin_can_switch_to_any_active_company_without_direct_membership(): void
    {
        $user = User::factory()->create(['email' => 'tenant-super-admin@example.test']);
        $user->assignRole(Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']));
        $company = $this->createCompany('super-admin-company');

        $this->actingAs($user)
            ->post('/companies/'.$company->id.'/switch')
            ->assertRedirect('/')
            ->assertSessionHas('active_company_id', $company->id);
    }

    public function test_user_can_switch_between_active_companies_without_settings_access(): void
    {
        $user = User::factory()->create();
        $firstCompany = $this->createCompany('first-company');
        $secondCompany = $this->createCompany('second-company');
        $inactiveCompany = $this->createCompany('inactive-company', false);
        $blockedCompany = $this->createCompany('blocked-company', true, true);

        $user->companies()->attach($firstCompany->id, ['is_active' => true]);
        $user->companies()->attach($secondCompany->id, ['is_active' => true]);
        $user->companies()->attach($inactiveCompany->id, ['is_active' => true]);
        $user->companies()->attach($blockedCompany->id, ['is_active' => true]);

        $this->actingAs($user)
            ->withSession(['active_company_id' => $firstCompany->id])
            ->from('/dashboard')
            ->post('/companies/'.$secondCompany->id.'/switch')
            ->assertRedirect('/dashboard')
            ->assertSessionHas('active_company_id', $secondCompany->id);

        $this->get('/companies')
            ->assertOk()
            ->assertExactJson([
                ['id' => $firstCompany->id, 'name' => 'First-company', 'role' => 'employee'],
                ['id' => $secondCompany->id, 'name' => 'Second-company', 'role' => 'employee'],
            ]);
    }

    public function test_blocked_active_company_ends_the_session(): void
    {
        $user = User::factory()->create();
        $blockedCompany = $this->createCompany('blocked-company', true, true);
        $user->companies()->attach($blockedCompany->id, ['is_active' => true]);

        $this->actingAs($user)
            ->withSession(['active_company_id' => $blockedCompany->id])
            ->get('/_test/current-company')
            ->assertRedirect('/login?blocked=1');

        $this->assertGuest();
    }

    public function test_cabinet_user_only_gets_companies_with_an_active_mandate(): void
    {
        $cabinet = Cabinet::create(['name' => 'Cabinet actif', 'status' => 'active']);
        $user = User::factory()->create(['type' => 'CABINET']);
        $user->cabinets()->attach($cabinet->id, ['role' => 'admin', 'is_active' => true]);
        $company = $this->createCompany('cabinet-company');
        $company->update(['cabinet_id' => $cabinet->id, 'management_mode' => 'CABINET_MANAGED']);
        CabinetCompanyAccess::create([
            'cabinet_id' => $cabinet->id,
            'company_id' => $company->id,
            'access_level' => 'full',
            'permissions' => ['modules' => ['accounting' => ['can_view' => true, 'can_edit' => false]]],
            'mandate' => true,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->get('/_test/current-company')
            ->assertOk()
            ->assertJson(['company_id' => $company->id]);

        $this->get('/me/companies')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment(['id' => $company->id, 'management_mode' => 'CABINET_MANAGED']);
    }

    public function test_self_managed_company_without_explicit_mandate_is_denied_to_cabinet(): void
    {
        $cabinet = Cabinet::create(['name' => 'Cabinet sans mandat', 'status' => 'active']);
        $user = User::factory()->create(['type' => 'CABINET']);
        $user->cabinets()->attach($cabinet->id, ['role' => 'admin', 'is_active' => true]);
        $company = $this->createCompany('self-managed-company');
        $company->update(['cabinet_id' => $cabinet->id, 'management_mode' => 'SELF_MANAGED']);
        CabinetCompanyAccess::create([
            'cabinet_id' => $cabinet->id,
            'company_id' => $company->id,
            'access_level' => 'read',
            'permissions' => ['modules' => ['accounting' => ['can_view' => true]]],
            'mandate' => false,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->get('/_test/current-company')
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_revoking_a_cabinet_link_blocks_the_next_request_immediately(): void
    {
        $cabinet = Cabinet::create(['name' => 'Cabinet révocation', 'status' => 'active']);
        $user = User::factory()->create(['type' => 'CABINET']);
        $user->cabinets()->attach($cabinet->id, ['role' => 'admin', 'is_active' => true]);
        $company = $this->createCompany('revoked-company');
        $company->update(['cabinet_id' => $cabinet->id, 'management_mode' => 'HYBRID']);
        $link = CabinetCompanyAccess::create([
            'cabinet_id' => $cabinet->id,
            'company_id' => $company->id,
            'access_level' => 'explicit',
            'permissions' => ['modules' => ['accounting' => ['can_view' => true, 'can_edit' => false]]],
            'mandate' => true,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->get('/_test/current-company')
            ->assertOk();

        $link->update(['is_active' => false]);

        $this->get('/_test/current-company')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_company_id_tampering_is_forbidden_and_audited(): void
    {
        $user = User::factory()->create();
        $companyA = $this->createCompany('scope-company-a');
        $companyB = $this->createCompany('scope-company-b');
        $user->companies()->attach($companyA->id, ['role' => 'admin-company', 'is_active' => true]);
        $user->companies()->attach($companyB->id, ['role' => 'admin-company', 'is_active' => true]);

        $this->actingAs($user)
            ->withSession(['active_company_id' => $companyA->id])
            ->post('/_test/tenant-scope', ['company_id' => $companyB->id])
            ->assertForbidden();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'company_id' => $companyA->id,
            'action' => 'company.scope_mismatch',
            'result' => 'denied',
        ]);
    }

    public function test_switch_endpoint_rejects_an_unaffiliated_company_and_records_the_denial(): void
    {
        $user = User::factory()->create();
        $companyA = $this->createCompany('switch-company-a');
        $companyB = $this->createCompany('switch-company-b');
        $user->companies()->attach($companyA->id, ['role' => 'employee', 'is_active' => true]);

        $this->actingAs($user)
            ->withSession(['active_company_id' => $companyA->id])
            ->post('/auth/switch-company', ['company_id' => $companyB->id])
            ->assertForbidden();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'tenant.access_denied',
            'resource' => 'tenant.company.switch',
            'result' => 'denied',
        ]);
        $this->assertSame($companyA->id, session('active_company_id'));
    }

    public function test_multi_company_user_must_choose_a_company_before_business_access(): void
    {
        $user = User::factory()->create();
        $companyA = $this->createCompany('choose-company-a');
        $companyB = $this->createCompany('choose-company-b');
        $user->companies()->attach($companyA->id, ['role' => 'employee', 'is_active' => true]);
        $user->companies()->attach($companyB->id, ['role' => 'employee', 'is_active' => true]);

        $this->actingAs($user)
            ->get('/_test/tenant-required')
            ->assertRedirect(route('companies.choose'));

        $this->get('/companies/select')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Companies/Select')
                ->has('companies', 2));

        $this->postJson('/auth/switch-company', ['company_id' => $companyB->id])
            ->assertOk()
            ->assertJson(['id' => $companyB->id]);

        $this->get('/_test/tenant-required')
            ->assertOk()
            ->assertJson(['company_id' => $companyB->id]);
    }

    public function test_revoked_company_membership_blocks_the_next_scoped_request(): void
    {
        $user = User::factory()->create();
        $company = $this->createCompany('revoked-company-membership');
        $user->companies()->attach($company->id, ['role' => 'employee', 'is_active' => true]);

        $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->get('/_test/current-company')
            ->assertOk();

        $user->companies()->updateExistingPivot($company->id, ['is_active' => false]);

        $this->get('/_test/current-company')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_cabinet_module_permissions_are_enforced_for_business_actions(): void
    {
        $cabinet = Cabinet::create(['name' => 'Cabinet permissions', 'status' => 'active']);
        $user = User::factory()->create(['type' => 'CABINET']);
        $user->cabinets()->attach($cabinet->id, ['role' => 'member', 'is_active' => true]);
        $company = $this->createCompany('permission-company');
        $company->update(['cabinet_id' => $cabinet->id, 'management_mode' => 'HYBRID']);
        CabinetCompanyAccess::create([
            'cabinet_id' => $cabinet->id,
            'company_id' => $company->id,
            'access_level' => 'explicit',
            'permissions' => ['modules' => ['accounting' => ['can_view' => true, 'can_create' => false, 'can_edit' => false]]],
            'mandate' => true,
            'is_active' => true,
        ]);

        $this->actingAs($user)->withSession(['active_company_id' => $company->id]);
        $this->get('/_test/cabinet-accounting')->assertOk();
        $this->post('/_test/cabinet-accounting')->assertForbidden();
    }

    public function test_module_permissions_are_scoped_to_the_active_company_even_when_global_grants_exist(): void
    {
        $user = User::factory()->create();
        $companyA = $this->createCompany('module-scope-a');
        $companyB = $this->createCompany('module-scope-b');
        $module = \App\Models\SystemModule::updateOrCreate(
            ['code' => 'accounting'],
            [
                'name' => 'Comptabilité',
                'route' => 'accounting.index',
                'is_active' => true,
                'is_base_module' => false,
                'display_order' => 1,
            ],
        );
        $user->modules()->attach($module->id, [
            'can_view' => true,
            'can_create' => true,
            'can_edit' => true,
            'can_delete' => true,
        ]);
        $payrollPermission = Permission::findOrCreate('payroll.calculate', 'web');
        $managerRole = Role::firstOrCreate(['name' => 'manager', 'guard_name' => 'web']);
        $managerRole->givePermissionTo($payrollPermission);
        $user->assignRole($managerRole);
        $user->companies()->attach($companyA->id, [
            'role' => 'manager',
            'is_active' => true,
            'permissions' => json_encode(['modules' => [
                'accounting' => ['can_view' => true, 'can_create' => false],
            ]]),
        ]);
        $user->companies()->attach($companyB->id, [
            'role' => 'employee',
            'is_active' => true,
            'permissions' => json_encode(['modules' => [
                'accounting' => ['can_view' => false, 'can_create' => false],
            ]]),
        ]);

        $this->actingAs($user)
            ->withSession(['active_company_id' => $companyA->id])
            ->get('/_test/company-accounting')
            ->assertOk();
        $this->get('/_test/company-dashboard')->assertOk();
        $this->get('/_test/company-role')->assertJson([
            'is_manager' => true,
            'can_calculate_payroll' => true,
        ]);

        $this->withSession(['active_company_id' => $companyB->id])
            ->get('/_test/company-accounting')
            ->assertForbidden();
        $this->get('/_test/company-dashboard')->assertOk();
        $this->get('/_test/company-role')->assertJson([
            'is_manager' => false,
            'can_calculate_payroll' => false,
        ]);
    }

    private function createCompany(string $slug, bool $isActive = true, bool $isBlocked = false): Company
    {
        return Company::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => $isActive,
            'is_blocked' => $isBlocked,
        ]);
    }
}
