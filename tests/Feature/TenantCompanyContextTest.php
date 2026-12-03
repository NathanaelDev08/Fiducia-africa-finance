<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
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
        $user->assignRole(Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']));
        $company = $this->createCompany('inactive-membership');
        $user->companies()->attach($company->id, ['is_active' => false]);

        $this->actingAs($user)
            ->post('/companies/'.$company->id.'/switch')
            ->assertForbidden();

        $this->assertFalse(session()->has('active_company_id'));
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
