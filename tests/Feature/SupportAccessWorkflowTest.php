<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\SupportAccessRequest;
use App\Models\User;
use App\Services\CompanyUsageService;
use App\Services\SupportAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SupportAccessWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app['cache']->forget('spatie.permission.cache');
        Mail::fake();
        Role::firstOrCreate(['name' => 'support', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin-company', 'guard_name' => 'web']);
    }

    private function company(string $slug): Company
    {
        return Company::create([
            'name' => 'Tenant '.$slug,
            'slug' => $slug,
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
            'is_blocked' => false,
        ]);
    }

    private function supportRequest(Company $company, User $supportUser): SupportAccessRequest
    {
        return SupportAccessRequest::create([
            'company_id' => $company->id,
            'support_user_id' => $supportUser->id,
            'status' => 'pending',
            'reason' => 'Résoudre un problème signalé par le tenant.',
            'requested_at' => now(),
        ]);
    }

    public function test_tenant_admin_approval_is_required_before_a_temporary_session(): void
    {
        $company = $this->company('support-workflow');
        $tenantAdmin = User::factory()->create(['email' => 'tenant-admin-support@example.com']);
        $tenantAdmin->companies()->attach($company->id, ['role' => 'admin', 'is_active' => true]);
        $supportUser = User::factory()->create([
            'email' => 'support-workflow@example.com',
            'is_support_account' => true,
            'is_active' => true,
        ]);
        $supportUser->assignRole('support');
        $supportRequest = $this->supportRequest($company, $supportUser);

        $this->actingAs($tenantAdmin)
            ->post("/parametrage/support-requests/{$supportRequest->id}/approve")
            ->assertRedirect();

        $this->assertSame('approved', $supportRequest->fresh()->status);
        $activeRequest = app(SupportAccessService::class)->startSession($supportRequest->fresh(), $supportUser);

        $this->assertSame('active', $activeRequest->status);
        $this->assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $supportUser->id,
            'is_active' => true,
        ]);
        $this->assertTrue($supportUser->fresh()->hasRole('admin-company'));
        $this->assertTrue($supportUser->fresh()->modules()->exists());

        app(SupportAccessService::class)->revoke($activeRequest, $tenantAdmin);

        $this->assertDatabaseMissing('company_user', [
            'company_id' => $company->id,
            'user_id' => $supportUser->id,
        ]);
        $this->assertTrue($supportUser->fresh()->hasRole('support'));
        $this->assertFalse($supportUser->fresh()->modules()->exists());
        $this->assertDatabaseHas('support_access_audits', [
            'support_access_request_id' => $supportRequest->id,
            'action' => 'revoked',
        ]);
    }

    public function test_non_admin_tenant_member_cannot_approve_a_support_request(): void
    {
        $company = $this->company('support-deny-non-admin');
        $member = User::factory()->create(['email' => 'tenant-member-support@example.com']);
        $member->companies()->attach($company->id, ['role' => 'employee', 'is_active' => true]);
        $supportUser = User::factory()->create([
            'email' => 'support-non-admin@example.com',
            'is_support_account' => true,
        ]);
        $supportUser->assignRole('support');
        $supportRequest = $this->supportRequest($company, $supportUser);

        $this->actingAs($member)
            ->post("/parametrage/support-requests/{$supportRequest->id}/approve")
            ->assertForbidden();

        $this->assertSame('pending', $supportRequest->fresh()->status);
    }

    public function test_logging_out_ends_the_temporary_tenant_access(): void
    {
        $company = $this->company('support-logout');
        $tenantAdmin = User::factory()->create(['email' => 'tenant-admin-logout@example.com']);
        $supportUser = User::factory()->create([
            'email' => 'support-logout@example.com',
            'is_support_account' => true,
            'is_active' => true,
        ]);
        $supportUser->assignRole('support');
        $supportRequest = $this->supportRequest($company, $supportUser);
        $service = app(SupportAccessService::class);
        $service->approve($supportRequest, $tenantAdmin);
        $activeRequest = $service->startSession($supportRequest->fresh(), $supportUser);

        $this->actingAs($supportUser)
            ->withSession([
                'support_access_request_id' => $activeRequest->id,
                'active_company_id' => $company->id,
            ])
            ->post('/logout');

        $this->assertSame('ended', $supportRequest->fresh()->status);
        $this->assertDatabaseMissing('company_user', [
            'company_id' => $company->id,
            'user_id' => $supportUser->id,
        ]);
        $this->assertTrue($supportUser->fresh()->hasRole('support'));
    }

    public function test_support_account_can_change_its_password_without_a_tenant_session(): void
    {
        $supportUser = User::factory()->create([
            'email' => 'support-password-change@example.com',
            'is_support_account' => true,
            'is_active' => true,
            'must_change_password' => true,
        ]);
        $supportUser->assignRole('support');

        $response = $this->actingAs($supportUser)->get('/password/change');

        $this->assertSame(
            200,
            $response->status(),
            'Unexpected redirect to '.$response->headers->get('Location'),
        );
    }

    public function test_expired_session_restores_the_support_account_and_expires_approval(): void
    {
        $company = $this->company('support-expiration');
        $tenantAdmin = User::factory()->create(['email' => 'tenant-admin-expiration@example.com']);
        $supportUser = User::factory()->create([
            'email' => 'support-expiration@example.com',
            'is_support_account' => true,
            'is_active' => true,
        ]);
        $supportUser->assignRole('support');
        $supportRequest = $this->supportRequest($company, $supportUser);
        $service = app(SupportAccessService::class);
        $service->approve($supportRequest, $tenantAdmin);
        $activeRequest = $service->startSession($supportRequest->fresh(), $supportUser);
        $activeRequest->update(['expires_at' => now()->subSecond()]);

        $service->expire($activeRequest->fresh());

        $this->assertSame('expired', $supportRequest->fresh()->status);
        $this->assertDatabaseMissing('company_user', [
            'company_id' => $company->id,
            'user_id' => $supportUser->id,
        ]);
        $this->assertTrue($supportUser->fresh()->hasRole('support'));

        $secondRequest = $this->supportRequest($company, $supportUser);
        $service->approve($secondRequest, $tenantAdmin);
        $secondRequest->update(['approval_expires_at' => now()->subSecond()]);
        $service->expireApproval($secondRequest->fresh());

        $this->assertSame('expired', $secondRequest->fresh()->status);
        $this->assertDatabaseHas('support_access_audits', [
            'support_access_request_id' => $secondRequest->id,
            'actor_user_id' => null,
            'action' => 'approval_expired',
        ]);
    }

    public function test_usage_metrics_exclude_support_activity_and_execute_with_sqlite(): void
    {
        $company = $this->company('support-metrics');
        $regularUser = User::factory()->create(['email' => 'regular-metrics@example.com']);
        $supportUser = User::factory()->create([
            'email' => 'support-metrics@example.com',
            'is_support_account' => true,
        ]);

        foreach ([$regularUser, $supportUser] as $user) {
            DB::table('telemetry_events')->insert([
                'event_name' => 'page_view',
                'user_id' => $user->id,
                'company_id' => $company->id,
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $usage = app(CompanyUsageService::class);
        $overview = $usage->overview();
        $companyMetrics = $usage->companies()->firstOrFail();

        $this->assertSame(1, $overview['active_users_30d']);
        $this->assertSame(1, $overview['page_views_30d']);
        $this->assertSame(1, $companyMetrics->active_users_30d);
        $this->assertSame(1, $companyMetrics->page_views_30d);
    }
}
