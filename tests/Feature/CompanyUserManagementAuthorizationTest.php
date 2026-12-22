<?php

namespace Tests\Feature;

use App\Mail\UserActivationMail;
use App\Models\Cabinet;
use App\Models\CabinetCompanyAccess;
use App\Models\Company;
use App\Models\SystemModule;
use App\Models\User;
use App\Services\UserActivationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CompanyUserManagementAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app['cache']->forget('spatie.permission.cache');
        Mail::fake();

        foreach (['super-admin', 'admin-company', 'employee', 'manager', 'accountant', 'hr-manager'] as $name) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
    }

    protected function makeCompany(string $slug): Company
    {
        return Company::create([
            'name' => 'Acme '.$slug,
            'slug' => $slug,
            'short_name' => 'ACME',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
    }

    protected function makeModule(string $code): SystemModule
    {
        return SystemModule::updateOrCreate(
            ['code' => $code],
            [
                'name' => ucfirst($code),
                'route' => "$code.index",
                'description' => 'Test',
                'is_base_module' => false,
                'display_order' => 1,
                'is_active' => true,
            ]
        );
    }

    public function test_company_admin_cannot_manage_users_at_all(): void
    {
        $company = $this->makeCompany('acme-1');
        $companyAdmin = User::factory()->create(['email' => 'company-admin@example.com']);
        $companyAdmin->companies()->attach($company->id, ['role' => 'admin', 'is_active' => true]);
        $companyAdmin->assignRole('admin-company');

        $module = $this->makeModule('hr');

        $response = $this->actingAs($companyAdmin)->post('/super-admin/users', [
            'name' => 'New employee',
            'email' => 'new-employee@example.com',
            'company_id' => $company->id,
            'role' => 'employee',
            'modules' => [$module->id],
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseMissing('users', ['email' => 'new-employee@example.com']);
    }

    public function test_super_admin_can_create_company_admin_with_direct_password(): void
    {
        $superAdmin = User::factory()->create(['email' => 'super-admin-company@fiducia-africa.local']);
        $superAdmin->assignRole('super-admin');
        $this->makeModule('settings');

        $response = $this->actingAs($superAdmin)->post('/super-admin/companies', [
            'name' => 'Entreprise mot de passe',
            'short_name' => 'EMP',
            'email' => 'contact@entreprise.test',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'tax_regime' => 'reel_simplifie',
            'admin_name' => 'Administrateur entreprise',
            'admin_email' => 'admin@entreprise.test',
            'admin_password' => 'MotDePasse123',
            'admin_password_confirmation' => 'MotDePasse123',
        ]);

        $response->assertRedirect('/super-admin/companies');
        $company = Company::where('name', 'Entreprise mot de passe')->first();
        $admin = User::where('email', 'admin@entreprise.test')->first();

        $this->assertNotNull($company);
        $this->assertNotNull($admin);
        $this->assertTrue($admin->companies()->where('companies.id', $company->id)->exists());
        $this->assertTrue($admin->hasRole('admin-company'));
        $this->assertFalse((bool) $admin->must_change_password);
        $this->assertFalse((bool) $admin->first_login_otp_required);
        $this->assertTrue(password_verify('MotDePasse123', $admin->password));
    }

    public function test_super_admin_can_create_cabinet_with_private_company_and_owner_access(): void
    {
        $superAdmin = User::factory()->create(['email' => 'super-admin-cabinet@fiducia-africa.local']);
        $superAdmin->assignRole('super-admin');

        $response = $this->actingAs($superAdmin)->withHeader('X-Inertia', 'true')->post('/super-admin/cabinets', [
            'name' => 'Cabinet Comptable K',
            'admin_name' => 'Propriétaire Cabinet',
            'admin_email' => 'owner@cabinet-k.test',
            'admin_password' => 'MotDePasse123',
            'admin_password_confirmation' => 'MotDePasse123',
        ]);

        $response->assertRedirect(route('super-admin.cabinets.index'));
        $cabinet = Cabinet::query()->where('name', 'Cabinet Comptable K')->firstOrFail();
        $owner = User::query()->where('email', 'owner@cabinet-k.test')->firstOrFail();

        $this->assertNotNull($cabinet->company_id);
        $this->assertSame($cabinet->id, $cabinet->company->cabinet_id);
        $this->assertSame('CABINET', $owner->type);
        $this->assertDatabaseHas('cabinet_memberships', [
            'cabinet_id' => $cabinet->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'is_active' => true,
        ]);
        $this->assertStringContainsString('Mot de passe : MotDePasse123', $response->getSession()->get('access_message'));
    }

    public function test_super_admin_can_initialize_a_legacy_cabinet_workspace_idempotently(): void
    {
        $cabinet = Cabinet::create(['name' => 'Cabinet Historique', 'status' => 'active']);
        $owner = User::factory()->create(['type' => 'CABINET']);
        $owner->cabinets()->attach($cabinet->id, ['role' => 'owner', 'is_active' => true]);
        $superAdmin = User::factory()->create(['email' => 'legacy-cabinet-admin@fiducia-africa.local']);
        $superAdmin->assignRole('super-admin');

        $this->actingAs($superAdmin)
            ->post(route('super-admin.cabinets.initialize-workspace', $cabinet))
            ->assertRedirect(route('super-admin.cabinets.index'));
        $companyId = $cabinet->fresh()->company_id;
        $this->assertNotNull($companyId);

        $this->post(route('super-admin.cabinets.initialize-workspace', $cabinet))
            ->assertRedirect(route('super-admin.cabinets.index'));
        $this->assertSame($companyId, $cabinet->fresh()->company_id);
        $this->assertSame(1, Company::query()->where('cabinet_id', $cabinet->id)->count());

        $this->actingAs($owner)
            ->get('/me/companies')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment(['id' => $companyId]);
    }

    public function test_cabinet_owner_can_create_client_company_with_copyable_primary_admin_access(): void
    {
        $cabinet = Cabinet::create(['name' => 'Cabinet Client Creator', 'status' => 'active']);
        $cabinetLedger = $this->makeCompany('cabinet-ledger');
        $cabinetLedger->update(['cabinet_id' => $cabinet->id, 'management_mode' => 'CABINET_MANAGED']);
        $cabinet->update(['company_id' => $cabinetLedger->id]);
        CabinetCompanyAccess::create([
            'cabinet_id' => $cabinet->id,
            'company_id' => $cabinetLedger->id,
            'access_level' => 'full',
            'permissions' => [
                'company' => ['manage_company' => true, 'manage_members' => true],
                'modules' => [],
            ],
            'mandate' => true,
            'is_active' => true,
        ]);
        $owner = User::factory()->create([
            'email' => 'cabinet-owner@client-creator.test',
            'type' => 'CABINET',
        ]);
        $owner->cabinets()->attach($cabinet->id, ['role' => 'owner', 'is_active' => true]);
        $module = $this->makeModule('settings');

        $response = $this->actingAs($owner)
            ->withHeader('X-Inertia', 'true')
            ->post('/companies', [
                'name' => 'Client Société K',
                'management_mode' => 'CABINET_MANAGED',
                'cabinet_id' => $cabinet->id,
                'admin_name' => 'Administrateur Client K',
                'admin_email' => 'admin@client-k.test',
                'admin_password' => 'MotDePasse123',
                'admin_password_confirmation' => 'MotDePasse123',
            ]);

        $response->assertRedirect(route('cabinet.dashboard'));
        $company = Company::query()->where('name', 'Client Société K')->firstOrFail();
        $admin = User::query()->where('email', 'admin@client-k.test')->firstOrFail();

        $this->assertSame($cabinet->id, $company->cabinet_id);
        $this->assertSame('COMPANY', $admin->type);
        $this->assertTrue($admin->companies()->whereKey($company->id)->exists());
        $this->assertTrue($admin->hasRole('admin-company'));
        $this->assertTrue($admin->hasModule($module->code));
        $this->assertStringContainsString('Entreprise : Client Société K', $response->getSession()->get('access_message'));
        $this->assertStringContainsString('Mot de passe : MotDePasse123', $response->getSession()->get('access_message'));
    }

    public function test_super_admin_can_create_user_for_any_company(): void
    {
        $company = $this->makeCompany('acme-2');
        $superAdmin = User::factory()->create(['email' => 'super-admin@fiducia-africa.local']);
        $superAdmin->assignRole('super-admin');

        $module = $this->makeModule('hr');

        $response = $this->actingAs($superAdmin)->post('/super-admin/users', [
            'name' => 'New employee',
            'email' => 'new-employee@example.com',
            'company_id' => $company->id,
            'role' => 'employee',
            'modules' => [$module->id],
        ]);

        $response->assertRedirect();
        $user = User::where('email', 'new-employee@example.com')->first();
        $this->assertNotNull($user);
        $activationUrl = $response->getSession()->get('activation_url');
        $this->assertIsString($activationUrl);
        $path = parse_url($activationUrl, PHP_URL_PATH);
        $this->assertIsString($path);
        $this->assertTrue(app(UserActivationService::class)->isValid($user, basename($path)));
        $createdUser = $response->getSession()->get('created_user');
        $this->assertSame('new-employee@example.com', $createdUser['email']);
        $this->assertSame('Acme acme-2', $createdUser['company']);
        $this->assertSame('Employé', $createdUser['role']);
        $this->assertSame(['Hr'], $createdUser['modules']);
        $this->assertTrue($createdUser['email_sent']);
        $this->assertTrue((bool) $user->must_change_password);
        $this->assertFalse($user->hasRole('super-admin'));
        $this->assertTrue($user->hasModule('hr'));
    }

    public function test_super_admin_can_create_user_with_direct_password_and_copyable_access_message(): void
    {
        $company = $this->makeCompany('acme-direct-password');
        $superAdmin = User::factory()->create(['email' => 'super-admin-direct@fiducia-africa.local']);
        $superAdmin->assignRole('super-admin');
        $module = $this->makeModule('hr');

        $response = $this->actingAs($superAdmin)->post('/super-admin/users', [
            'name' => 'Direct password employee',
            'email' => 'direct-password@example.com',
            'company_id' => $company->id,
            'role' => 'employee',
            'modules' => [$module->id],
            'password' => 'MotDePasse123',
            'password_confirmation' => 'MotDePasse123',
        ]);

        $response->assertRedirect();
        $user = User::where('email', 'direct-password@example.com')->firstOrFail();
        $this->assertFalse((bool) $user->must_change_password);
        $this->assertFalse((bool) $user->first_login_otp_required);
        $this->assertTrue(password_verify('MotDePasse123', $user->password));
        $this->assertStringContainsString('Mot de passe : MotDePasse123', $response->getSession()->get('access_message'));
    }

    public function test_module_permissions_are_persisted_for_created_user(): void
    {
        $company = $this->makeCompany('acme-3');
        $superAdmin = User::factory()->create(['email' => 'super-admin2@fiducia-africa.local']);
        $superAdmin->assignRole('super-admin');

        $module = $this->makeModule('settings');

        $response = $this->actingAs($superAdmin)->post('/super-admin/users', [
            'name' => 'New settings user',
            'email' => 'settings-user@example.com',
            'company_id' => $company->id,
            'role' => 'employee',
            'modules' => [$module->id],
            'password' => 'MotDePasse123',
            'password_confirmation' => 'MotDePasse123',
            'module_permissions' => [[
                'module_id' => $module->id,
                'can_view' => true,
                'can_create' => true,
                'can_edit' => false,
                'can_delete' => false,
            ]],
        ]);

        $response->assertRedirect();
        $user = User::where('email', 'settings-user@example.com')->first();
        $this->assertNotNull($user);

        $pivot = $user->modules()->where('system_modules.id', $module->id)->first()?->pivot;
        $this->assertNotNull($pivot);
        $this->assertTrue((bool) $pivot->can_view);
        $this->assertTrue((bool) $pivot->can_create);
        $this->assertFalse((bool) $pivot->can_edit);
        $this->assertFalse((bool) $pivot->can_delete);
        $membership = json_decode(
            DB::table('company_user')->where('company_id', $company->id)->where('user_id', $user->id)->value('permissions'),
            true,
        );
        $this->assertSame([
            'can_view' => true,
            'can_create' => true,
            'can_edit' => false,
            'can_delete' => false,
        ], $membership['modules']['settings']);
    }

    public function test_company_admin_can_create_users_for_the_active_company(): void
    {
        $company = $this->makeCompany('acme-admin-create');
        $companyAdmin = User::factory()->create(['email' => 'tenant-admin@example.com']);
        $companyAdmin->companies()->attach($company->id, ['role' => 'admin', 'is_active' => true]);
        $companyAdmin->assignRole('admin-company');
        $module = $this->makeModule('hr');

        $response = $this->actingAs($companyAdmin)->post('/parametrage/users', [
            'name' => 'Tenant employee',
            'email' => 'tenant-employee@example.com',
            'role' => 'employee',
            'modules' => [$module->id],
            'module_permissions' => [[
                'module_id' => $module->id,
                'can_view' => true,
                'can_create' => false,
                'can_edit' => false,
                'can_delete' => false,
            ]],
        ]);

        $response->assertRedirect();
        $activationUrl = $response->getSession()->get('activation_url');
        $this->assertIsString($activationUrl);
        $user = User::where('email', 'tenant-employee@example.com')->firstOrFail();
        $path = parse_url($activationUrl, PHP_URL_PATH);
        $this->assertIsString($path);
        $this->assertTrue(app(UserActivationService::class)->isValid($user, basename($path)));
        $createdUser = $response->getSession()->get('created_user');
        $this->assertSame('tenant-employee@example.com', $createdUser['email']);
        $this->assertSame('Acme acme-admin-create', $createdUser['company']);
        $this->assertSame('Employé', $createdUser['role']);
        $this->assertSame(['Hr'], $createdUser['modules']);
        $this->assertTrue($createdUser['email_sent']);
        $this->assertTrue($user->companies()->where('companies.id', $company->id)->exists());
        $this->assertNull($user->email_verified_at);
        $this->assertTrue($user->first_login_otp_required);
        $this->assertNotNull($user->activation_token_hash);
        Mail::assertSent(UserActivationMail::class, function (UserActivationMail $mail): bool {
            $html = $mail->render();

            return str_contains($html, 'tenant-employee@example.com')
                && str_contains($html, 'Activer mon compte')
                && str_contains($html, route('login'))
                && str_contains($html, 'code à usage unique')
                && str_contains($html, 'Employé')
                && str_contains($html, 'Hr');
        });
    }

    public function test_company_admin_receives_a_copyable_activation_link_when_invitation_email_fails(): void
    {
        $company = $this->makeCompany('acme-admin-mail-failure');
        $companyAdmin = User::factory()->create(['email' => 'tenant-admin-mail@example.com']);
        $companyAdmin->companies()->attach($company->id, ['role' => 'admin', 'is_active' => true]);
        $companyAdmin->assignRole('admin-company');
        $module = $this->makeModule('hr');

        $activation = \Mockery::mock(UserActivationService::class)->makePartial();
        $activation->shouldReceive('send')->once()->andReturn(false);
        $this->app->instance(UserActivationService::class, $activation);

        $response = $this->actingAs($companyAdmin)->post('/parametrage/users', [
            'name' => 'Invitee after mail failure',
            'email' => 'invitee-mail-failure@example.com',
            'role' => 'employee',
            'modules' => [$module->id],
        ]);

        $response->assertRedirect()->assertSessionHas('error');
        $user = User::where('email', 'invitee-mail-failure@example.com')->firstOrFail();
        $activationUrl = $response->getSession()->get('activation_url');

        $this->assertIsString($activationUrl);
        $path = parse_url($activationUrl, PHP_URL_PATH);
        $this->assertIsString($path);
        $this->assertMatchesRegularExpression(
            '#^/activation/'.$user->id.'/[A-Za-z0-9]{64}$#',
            $path
        );
        $token = basename($path);
        $this->assertTrue($activation->isValid($user, $token));
    }

    public function test_company_admin_receives_a_new_copyable_link_when_resending_invitation_fails(): void
    {
        $company = $this->makeCompany('acme-admin-resend-mail-failure');
        $companyAdmin = User::factory()->create(['email' => 'tenant-admin-resend@example.com']);
        $companyAdmin->companies()->attach($company->id, ['role' => 'admin', 'is_active' => true]);
        $companyAdmin->assignRole('admin-company');
        $user = User::factory()->create([
            'email' => 'invitee-resend-failure@example.com',
            'email_verified_at' => null,
        ]);
        $user->companies()->attach($company->id, ['role' => 'employee', 'is_active' => true]);

        $activation = \Mockery::mock(UserActivationService::class)->makePartial();
        $activation->shouldReceive('send')->once()->andReturn(false);
        $this->app->instance(UserActivationService::class, $activation);

        $response = $this->actingAs($companyAdmin)->post("/parametrage/users/{$user->id}/resend-activation");

        $response->assertRedirect()->assertSessionHas('error');
        $activationUrl = $response->getSession()->get('activation_url');
        $this->assertIsString($activationUrl);
        $path = parse_url($activationUrl, PHP_URL_PATH);
        $this->assertIsString($path);
        $this->assertMatchesRegularExpression(
            '#^/activation/'.$user->id.'/[A-Za-z0-9]{64}$#',
            $path
        );
        $this->assertTrue($activation->isValid($user->fresh(), basename($path)));
    }

    public function test_company_admin_cannot_choose_another_tenant_or_privileged_role(): void
    {
        $company = $this->makeCompany('acme-admin-scope');
        $otherCompany = $this->makeCompany('acme-admin-other');
        $companyAdmin = User::factory()->create(['email' => 'tenant-admin-scope@example.com']);
        $companyAdmin->companies()->attach($company->id, ['role' => 'admin', 'is_active' => true]);
        $companyAdmin->assignRole('admin-company');
        $module = $this->makeModule('hr');

        $this->actingAs($companyAdmin)
            ->post('/parametrage/users', [
                'name' => 'Out of scope',
                'email' => 'out-of-scope@example.com',
                'company_id' => $otherCompany->id,
                'role' => 'employee',
                'modules' => [$module->id],
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $companyAdmin->id,
            'company_id' => $company->id,
            'action' => 'company.scope_mismatch',
            'result' => 'denied',
        ]);

        $this->actingAs($companyAdmin)
            ->post('/parametrage/users', [
                'name' => 'Privileged user',
                'email' => 'privileged-user@example.com',
                'role' => 'admin-company',
                'modules' => [$module->id],
            ])
            ->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'out-of-scope@example.com']);
        $this->assertDatabaseMissing('users', ['email' => 'privileged-user@example.com']);
    }

    public function test_company_admin_cannot_toggle_user_from_another_tenant(): void
    {
        $company = $this->makeCompany('acme-toggle-own');
        $otherCompany = $this->makeCompany('acme-toggle-other');
        $companyAdmin = User::factory()->create(['email' => 'tenant-admin-toggle@example.com']);
        $companyAdmin->companies()->attach($company->id, ['role' => 'admin', 'is_active' => true]);
        $companyAdmin->assignRole('admin-company');
        $otherUser = User::factory()->create(['email' => 'other-tenant-user@example.com']);
        $otherUser->companies()->attach($otherCompany->id, ['role' => 'employee', 'is_active' => true]);

        $this->actingAs($companyAdmin)
            ->post("/parametrage/users/{$otherUser->id}/toggle")
            ->assertNotFound();

        $this->assertDatabaseHas('company_user', [
            'company_id' => $otherCompany->id,
            'user_id' => $otherUser->id,
            'is_active' => true,
        ]);
    }

    public function test_company_admin_can_edit_member_and_grant_all_selected_module_actions_without_super_admin(): void
    {
        $company = $this->makeCompany('acme-edit-member');
        $companyAdmin = User::factory()->create(['email' => 'tenant-admin-edit@example.com']);
        $companyAdmin->companies()->attach($company->id, ['role' => 'admin', 'is_active' => true]);
        $companyAdmin->assignRole('admin-company');

        $member = User::factory()->create(['email' => 'existing-member@example.com']);
        $member->companies()->attach($company->id, ['role' => 'employee', 'is_active' => false]);
        $member->assignRole('employee');

        $hr = $this->makeModule('hr');
        $accounting = $this->makeModule('accounting');

        $this->actingAs($companyAdmin)
            ->put("/parametrage/users/{$member->id}", [
                'name' => 'KOKO ANGE INONCENT',
                'role' => 'manager',
                'modules' => [$hr->id, $accounting->id],
                'module_permissions' => [
                    [
                        'module_id' => $hr->id,
                        'can_view' => true,
                        'can_create' => true,
                        'can_edit' => true,
                        'can_delete' => true,
                    ],
                    [
                        'module_id' => $accounting->id,
                        'can_view' => true,
                        'can_create' => true,
                        'can_edit' => true,
                        'can_delete' => true,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $member->refresh();
        $this->assertSame('KOKO ANGE INONCENT', $member->name);
        $this->assertSame('employee', $member->getRoleNames()->first());
        $this->assertFalse($member->hasRole('super-admin'));
        $this->assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $member->id,
            'role' => 'manager',
            'is_active' => true,
        ]);

        $membershipPermissions = json_decode(
            DB::table('company_user')
                ->where('company_id', $company->id)
                ->where('user_id', $member->id)
                ->value('permissions'),
            true,
        );
        foreach ([$hr, $accounting] as $module) {
            $this->assertSame([
                'can_view' => true,
                'can_create' => true,
                'can_edit' => true,
                'can_delete' => true,
            ], $membershipPermissions['modules'][$module->code]);
        }
    }

    public function test_company_admin_cannot_edit_member_from_another_tenant(): void
    {
        $company = $this->makeCompany('acme-edit-own');
        $otherCompany = $this->makeCompany('acme-edit-other');
        $companyAdmin = User::factory()->create(['email' => 'tenant-admin-edit-scope@example.com']);
        $companyAdmin->companies()->attach($company->id, ['role' => 'admin', 'is_active' => true]);
        $companyAdmin->assignRole('admin-company');
        $member = User::factory()->create([
            'name' => 'Unchanged member',
            'email' => 'other-tenant-edit@example.com',
        ]);
        $member->companies()->attach($otherCompany->id, ['role' => 'employee', 'is_active' => true]);
        $member->assignRole('super-admin');

        $this->actingAs($companyAdmin)
            ->put("/parametrage/users/{$member->id}", [
                'name' => 'Unauthorized change',
                'role' => 'manager',
                'modules' => [$this->makeModule('hr')->id],
            ])
            ->assertNotFound();

        $this->assertSame('Unchanged member', $member->fresh()->name);
        $this->assertTrue($member->fresh()->hasRole('super-admin'));
    }

    public function test_company_admin_can_edit_only_this_company_access_for_a_shared_account(): void
    {
        $company = $this->makeCompany('acme-edit-shared');
        $otherCompany = $this->makeCompany('acme-edit-shared-other');
        $companyAdmin = User::factory()->create(['email' => 'tenant-admin-shared@example.com']);
        $companyAdmin->companies()->attach($company->id, ['role' => 'admin', 'is_active' => true]);
        $companyAdmin->assignRole('admin-company');
        $member = User::factory()->create(['email' => 'shared-member@example.com']);
        $member->companies()->attach($company->id, ['role' => 'employee', 'is_active' => true]);
        $member->companies()->attach($otherCompany->id, [
            'role' => 'employee',
            'is_active' => true,
            'permissions' => json_encode(['modules' => [
                'hr' => ['can_view' => false, 'can_create' => false],
            ]]),
        ]);
        $member->assignRole('employee');
        $module = $this->makeModule('hr');

        $this->actingAs($companyAdmin)
            ->put("/parametrage/users/{$member->id}", [
                'name' => 'Shared user',
                'role' => 'manager',
                'modules' => [$module->id],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $singleCompanyMember = User::factory()->create(['email' => 'single-company-member@example.com']);
        $singleCompanyMember->companies()->attach($company->id, ['role' => 'employee', 'is_active' => true]);
        $singleCompanyMember->assignRole('employee');

        $this->actingAs($companyAdmin)
            ->put("/parametrage/users/{$singleCompanyMember->id}", [
                'name' => 'Shared user',
                'role' => 'super-admin',
                'modules' => [$module->id],
            ])
            ->assertSessionHasErrors('role');

        $this->assertSame('employee', $member->fresh()->getRoleNames()->first());
        $this->assertSame('employee', $singleCompanyMember->fresh()->getRoleNames()->first());
        $this->assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $member->id,
            'role' => 'manager',
        ]);
        $this->assertDatabaseHas('company_user', [
            'company_id' => $otherCompany->id,
            'user_id' => $member->id,
            'role' => 'employee',
        ]);
        $otherCompanyPermissions = json_decode(
            DB::table('company_user')
                ->where('company_id', $otherCompany->id)
                ->where('user_id', $member->id)
                ->value('permissions'),
            true,
        );
        $this->assertFalse($otherCompanyPermissions['modules']['hr']['can_view']);
    }

    public function test_company_admin_can_associate_an_existing_account_without_changing_its_password(): void
    {
        $companyA = $this->makeCompany('shared-account-a');
        $companyB = $this->makeCompany('shared-account-b');
        $admin = User::factory()->create(['email' => 'shared-account-admin@example.com']);
        $admin->companies()->attach($companyA->id, ['role' => 'admin', 'is_active' => true]);
        $admin->assignRole('admin-company');
        $member = User::factory()->create([
            'email' => 'existing-account@example.com',
            'password' => 'ExistingPassword123',
        ]);
        $member->companies()->attach($companyB->id, [
            'role' => 'employee',
            'is_active' => true,
            'permissions' => json_encode(['modules' => [
                'accounting' => ['can_view' => false, 'can_create' => false],
            ]]),
        ]);
        $module = $this->makeModule('accounting');
        $passwordHash = $member->password;

        $this->actingAs($admin)
            ->post("/companies/{$companyA->id}/members", [
                'email' => 'EXISTING-ACCOUNT@example.com',
                'role' => 'employee',
                'permissions' => ['modules' => [
                    'accounting' => ['can_view' => true, 'can_create' => false],
                ]],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame($passwordHash, $member->fresh()->password);
        $this->assertSame(1, User::query()->where('email', 'existing-account@example.com')->count());
        $this->assertDatabaseHas('company_user', [
            'company_id' => $companyA->id,
            'user_id' => $member->id,
            'role' => 'employee',
            'is_active' => true,
        ]);

        $companyAPermissions = json_decode(
            DB::table('company_user')
                ->where('company_id', $companyA->id)
                ->where('user_id', $member->id)
                ->value('permissions'),
            true,
        );
        $companyBPermissions = json_decode(
            DB::table('company_user')
                ->where('company_id', $companyB->id)
                ->where('user_id', $member->id)
                ->value('permissions'),
            true,
        );
        $this->assertTrue($companyAPermissions['modules'][$module->code]['can_view']);
        $this->assertFalse($companyBPermissions['modules'][$module->code]['can_view']);
    }
}
