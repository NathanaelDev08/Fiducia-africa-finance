<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\SystemModule;
use App\Models\User;
use App\Modules\Reporting\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardDisplayModeTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->company = Company::create([
            'name' => 'Entreprise lanceur',
            'slug' => 'entreprise-lanceur',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create([
            'email' => 'launcher-user@example.test',
            'email_verified_at' => now(),
        ]);
        $this->user->companies()->attach($this->company->id, [
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($this->user)->withSession([
            'active_company_id' => $this->company->id,
        ]);
    }

    public function test_user_can_select_launcher_without_overwriting_dashboard_metrics(): void
    {
        $this->grantAccountingModule();

        \DB::table('dashboard_preferences')->insert([
            'user_id' => $this->user->id,
            'company_id' => $this->company->id,
            'preferences' => json_encode(['metrics' => ['sales', 'payroll']]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->from(route('settings.index', ['tab' => 'general']))
            ->patch(route('dashboard.preferences'), ['home_view' => 'launcher'])
            ->assertRedirect(route('settings.index', ['tab' => 'general']));

        $stored = \DB::table('dashboard_preferences')
            ->where('user_id', $this->user->id)
            ->where('company_id', $this->company->id)
            ->value('preferences');
        $preferences = is_string($stored) ? json_decode($stored, true) : $stored;

        $this->assertSame('launcher', $preferences['home_view']);
        $this->assertSame(['sales', 'payroll'], $preferences['metrics']);
    }

    public function test_launcher_is_the_selected_home_but_classic_dashboard_remains_available(): void
    {
        \DB::table('dashboard_preferences')->insert([
            'user_id' => $this->user->id,
            'company_id' => $this->company->id,
            'preferences' => json_encode(['home_view' => 'launcher']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get(route('dashboard'))
            ->assertRedirect(route('applications.index'));

        $this->get(route('applications.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('AppLauncher')
                ->has('apps', 2)
                ->where('apps.0.code', 'dashboard')
                ->where('apps.1.code', 'settings'));

        Cache::flush();
        $this->mock(DashboardService::class)
            ->shouldReceive('getOverview')
            ->once()
            ->withArgs(fn (Company $company, string $dateFrom, string $dateTo): bool =>
                $company->id === $this->company->id
                && $dateFrom === now()->startOfYear()->toDateString()
                && $dateTo === now()->endOfYear()->toDateString()
            )
            ->andReturn([
                'company' => [
                    'id' => $this->company->id,
                    'name' => $this->company->name,
                    'currency' => $this->company->currency,
                ],
                'metrics' => [],
                'alerts' => [],
                'generated_at' => now()->toISOString(),
                'recent_invoices' => [],
                'recent_receipts' => [],
                'recent_purchases' => [],
            ]);

        $classicResponse = $this->get('/dashboard?view=dashboard');
        $this->assertTrue($classicResponse->isOk(), $classicResponse->headers->get('Location') ?? $classicResponse->getContent());
        $classicResponse
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('dashboardPreferences.home_view', 'launcher')
                ->where('homeView', 'launcher'));
    }

    public function test_launcher_only_lists_modules_granted_to_the_user(): void
    {
        $this->grantAccountingModule();
        $this->grantModule('reports', 'Rapports', 100);
        $this->grantModule('cash', 'Caisse', 75);

        $this->get(route('applications.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('AppLauncher')
                ->has('apps', 5)
                ->where('currentCompany.name', $this->company->name)
                ->where('apps.0.code', 'dashboard')
                ->where('apps.1.code', 'accounting')
                ->where('apps.1.category', 'finance')
                ->where('apps.2.code', 'reports')
                ->where('apps.2.href', route('reporting.index'))
                ->where('apps.3.code', 'cash')
                ->where('apps.3.href', route('cash.index'))
                ->where('apps.4.code', 'settings'));

        $this->get(route('cash.index'))
            ->assertInertia(fn (Assert $page) => $page->component('Cash/Index'));
    }

    public function test_launcher_preference_is_shared_to_module_pages(): void
    {
        \DB::table('dashboard_preferences')->insert([
            'user_id' => $this->user->id,
            'company_id' => $this->company->id,
            'preferences' => json_encode(['home_view' => 'launcher']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->grantAccountingModule();

        $this->get(route('accounting.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Accounting/Index')
                ->where('homeView', 'launcher'));
    }

    public function test_home_view_is_resolved_for_single_company_user_without_session_company_id(): void
    {
        \DB::table('dashboard_preferences')->insert([
            'user_id' => $this->user->id,
            'company_id' => $this->company->id,
            'preferences' => json_encode(['home_view' => 'launcher']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->grantAccountingModule();

        $this->actingAs($this->user)
            ->flushSession()
            ->get(route('accounting.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Accounting/Index')
                ->where('homeView', 'launcher'));
    }

    private function grantAccountingModule(): void
    {
        $this->grantModule('accounting', 'Comptabilité', 1);
    }

    private function grantModule(string $code, string $name, int $displayOrder): void
    {
        $module = SystemModule::firstOrCreate(
            ['code' => $code],
            [
                'name' => $name,
                'is_base_module' => false,
                'display_order' => $displayOrder,
                'is_active' => true,
            ]
        );

        $this->user->modules()->syncWithoutDetaching([
            $module->id => [
                'can_view' => true,
                'can_create' => false,
                'can_edit' => false,
                'can_delete' => false,
            ],
        ]);
    }
}
