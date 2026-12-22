<?php

namespace Tests\Feature;

use App\Models\Cabinet;
use App\Models\CabinetCompanyAccess;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CabinetWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_lists_only_companies_with_an_active_cabinet_mandate(): void
    {
        $cabinet = Cabinet::create(['name' => 'Cabinet Alpha', 'status' => 'active']);
        $user = User::factory()->create(['type' => 'CABINET']);
        $user->cabinets()->attach($cabinet->id, ['role' => 'member', 'is_active' => true]);
        $visible = $this->createCompany($cabinet, 'Visible Client');
        $revoked = $this->createCompany($cabinet, 'Revoked Client', false);

        $this->actingAs($user)
            ->get(route('cabinet.dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Cabinet/Dashboard')
                ->where('cabinets.0.name', $cabinet->name)
                ->has('cabinets.0.companies', 1)
                ->where('cabinets.0.companies.0.id', $visible->id)
                ->missing('cabinets.0.companies.1.id'));

        $this->assertDatabaseHas('cabinet_company_access', [
            'cabinet_id' => $cabinet->id,
            'company_id' => $revoked->id,
            'is_active' => false,
        ]);
    }

    public function test_dashboard_separates_the_cabinets_own_company_from_client_companies(): void
    {
        $cabinet = Cabinet::create(['name' => 'Cabinet With Own Ledger', 'status' => 'active']);
        $user = User::factory()->create(['type' => 'CABINET']);
        $user->cabinets()->attach($cabinet->id, ['role' => 'owner', 'is_active' => true]);
        $ownCompany = Company::create([
            'name' => 'Cabinet Ledger',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
            'is_blocked' => false,
            'cabinet_id' => $cabinet->id,
            'management_mode' => 'CABINET_MANAGED',
        ]);
        $cabinet->update(['company_id' => $ownCompany->id]);
        CabinetCompanyAccess::create([
            'cabinet_id' => $cabinet->id,
            'company_id' => $ownCompany->id,
            'access_level' => 'full',
            'permissions' => [
                'company' => ['manage_company' => true, 'manage_members' => true],
                'modules' => ['accounting' => ['can_view' => true]],
            ],
            'mandate' => true,
            'is_active' => true,
        ]);
        $client = $this->createCompany($cabinet, 'Cabinet Client');

        $this->actingAs($user)
            ->get(route('cabinet.dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('cabinets.0.own_company.id', $ownCompany->id)
                ->has('cabinets.0.companies', 1)
                ->where('cabinets.0.companies.0.id', $client->id));
    }

    public function test_archiving_revokes_company_access_and_authorized_cabinet_can_restore_it(): void
    {
        $cabinet = Cabinet::create(['name' => 'Cabinet Archive', 'status' => 'active']);
        $user = User::factory()->create(['type' => 'CABINET']);
        $user->cabinets()->attach($cabinet->id, ['role' => 'owner', 'is_active' => true]);
        $company = $this->createCompany($cabinet, 'Archive Client');

        $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->from(route('cabinet.dashboard'))
            ->post(route('cabinet.companies.archive', $company))
            ->assertRedirect(route('cabinet.dashboard'))
            ->assertSessionMissing('active_company_id');

        $this->assertNotNull($company->fresh()->archived_at);
        $this->get('/me/companies')->assertOk()->assertExactJson([]);
        $this->post('/auth/switch-company', ['company_id' => $company->id])->assertForbidden();

        $this->from(route('cabinet.dashboard'))
            ->post(route('cabinet.companies.restore', $company))
            ->assertRedirect(route('cabinet.dashboard'));

        $this->assertNull($company->fresh()->archived_at);
        $this->get('/me/companies')->assertOk()->assertJsonCount(1);
    }

    public function test_cabinet_cannot_manage_a_company_linked_to_another_cabinet(): void
    {
        $cabinetA = Cabinet::create(['name' => 'Cabinet A', 'status' => 'active']);
        $cabinetB = Cabinet::create(['name' => 'Cabinet B', 'status' => 'active']);
        $user = User::factory()->create(['type' => 'CABINET']);
        $user->cabinets()->attach($cabinetA->id, ['role' => 'owner', 'is_active' => true]);
        $company = $this->createCompany($cabinetB, 'Private Client');

        $this->actingAs($user)
            ->get(route('cabinet.companies.edit', $company))
            ->assertForbidden();
    }

    public function test_cabinet_member_can_manage_only_users_when_the_company_mandate_allows_it(): void
    {
        $cabinet = Cabinet::create(['name' => 'Cabinet User Access', 'status' => 'active']);
        $user = User::factory()->create(['type' => 'CABINET']);
        $user->cabinets()->attach($cabinet->id, [
            'role' => 'member',
            'permissions' => json_encode(['company' => ['manage_members' => true]]),
            'is_active' => true,
        ]);
        $company = $this->createCompany($cabinet, 'Managed Users');
        $company->cabinetAccess()->firstOrFail()->update([
            'permissions' => [
                'company' => ['manage_company' => false, 'manage_members' => true],
                'modules' => [],
            ],
        ]);
        $companyUser = User::factory()->create(['name' => 'Client User', 'email' => 'client-user@example.test']);
        $company->users()->attach($companyUser->id, ['role' => 'employee', 'is_active' => true]);

        $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->get('/parametrage?tab=user-management')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/Index')
                ->has('users', 1)
                ->where('users.0.email', 'client-user@example.test'));
    }

    public function test_cabinet_member_without_user_management_permission_is_denied(): void
    {
        $cabinet = Cabinet::create(['name' => 'Cabinet Read Only', 'status' => 'active']);
        $user = User::factory()->create(['type' => 'CABINET']);
        $user->cabinets()->attach($cabinet->id, ['role' => 'member', 'is_active' => true]);
        $company = $this->createCompany($cabinet, 'Read Only Client');

        $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->get('/parametrage?tab=user-management')
            ->assertForbidden();
    }

    private function createCompany(Cabinet $cabinet, string $name, bool $activeGrant = true): Company
    {
        $company = Company::create([
            'name' => $name,
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
            'is_blocked' => false,
            'cabinet_id' => $cabinet->id,
            'management_mode' => 'CABINET_MANAGED',
        ]);

        CabinetCompanyAccess::create([
            'cabinet_id' => $cabinet->id,
            'company_id' => $company->id,
            'access_level' => 'full',
            'permissions' => [
                'company' => ['manage_company' => true, 'manage_members' => true],
                'modules' => ['accounting' => ['can_view' => true, 'can_edit' => true]],
            ],
            'mandate' => true,
            'is_active' => $activeGrant,
        ]);

        return $company;
    }
}
