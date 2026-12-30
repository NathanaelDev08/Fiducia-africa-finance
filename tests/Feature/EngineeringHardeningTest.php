<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Traits\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EngineeringHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('tenant_scoped_items')) {
            Schema::create('tenant_scoped_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->string('label');
                $table->timestamps();
            });
        }
    }

    public function test_belongs_to_company_trait_isolates_queries_and_autofills_company_id(): void
    {
        $companyA = Company::create([
            'name' => 'Tenant A',
            'slug' => 'tenant-a-scope',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $companyB = Company::create([
            'name' => 'Tenant B',
            'slug' => 'tenant-b-scope',
            'currency' => 'EUR',
            'timezone' => 'Europe/Paris',
            'is_active' => true,
        ]);

        $modelClass = new class extends Model
        {
            use BelongsToCompany;

            protected $table = 'tenant_scoped_items';

            protected $fillable = ['company_id', 'label'];
        };

        app()->instance('current_company', $companyA);
        $itemA = $modelClass::create(['label' => 'Item A']);
        $this->assertSame($companyA->id, $itemA->company_id);

        app()->instance('current_company', $companyB);
        $itemB = $modelClass::create(['label' => 'Item B']);
        $this->assertSame($companyB->id, $itemB->company_id);

        // With company B active, only item B is visible.
        $this->assertSame(['Item B'], $modelClass::query()->pluck('label')->all());

        // Switching to company A reveals only item A.
        app()->instance('current_company', $companyA);
        $this->assertSame(['Item A'], $modelClass::query()->pluck('label')->all());

        // Explicit cross-tenant helper works when needed (e.g. super-admin / jobs).
        $this->assertSame(['Item B'], $modelClass::query()->forCompany($companyB)->pluck('label')->all());
        $this->assertCount(2, $modelClass::query()->withoutGlobalScope('company')->get());

        app()->forgetInstance('current_company');
        $this->assertCount(2, $modelClass::query()->get());
    }

    public function test_inertia_shares_active_company_currency_after_set_active_company_middleware(): void
    {
        $company = Company::create([
            'name' => 'Euro Company',
            'slug' => 'euro-company-currency',
            'currency' => 'EUR',
            'timezone' => 'Europe/Paris',
            'is_active' => true,
        ]);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->companies()->attach($company->id, ['role' => 'admin-company', 'is_active' => true]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentCompany.id', $company->id)
                ->where('currentCompany.currency', 'EUR'));
    }

    public function test_production_csp_uses_nonce_without_unsafe_inline_scripts(): void
    {
        config(['app.env' => 'production']);

        $response = $this->get('/login');
        $csp = (string) $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("'nonce-", $csp);
        $this->assertMatchesRegularExpression("/script-src[^;]*'nonce-[^']+'/", $csp);
        $this->assertDoesNotMatchRegularExpression("/script-src[^;]*'unsafe-inline'/", $csp);
    }

    public function test_module_policies_enforce_tenant_isolation_and_module_permissions(): void
    {
        $companyA = Company::create([
            'name' => 'Policy Tenant A',
            'slug' => 'policy-tenant-a',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $companyB = Company::create([
            'name' => 'Policy Tenant B',
            'slug' => 'policy-tenant-b',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $salesModule = \App\Models\SystemModule::firstOrCreate(
            ['code' => 'sales'],
            ['name' => 'Ventes', 'is_active' => true],
        );

        $clientA = \App\Modules\Sales\Models\Client::create([
            'company_id' => $companyA->id,
            'code' => 'CLI-A',
            'name' => 'Client A',
            'is_active' => true,
        ]);
        $invoiceA = \App\Modules\Sales\Models\SalesInvoice::create([
            'company_id' => $companyA->id,
            'client_id' => $clientA->id,
            'reference' => 'FV-A-1',
            'invoice_date' => '2026-12-01',
            'status' => 'draft',
            'total_ht' => 1000,
            'total_tax' => 0,
            'total_ttc' => 1000,
        ]);

        $viewer = User::factory()->create(['email_verified_at' => now()]);
        $viewer->companies()->attach($companyA->id, ['role' => 'employee', 'is_active' => true]);
        $viewer->modules()->attach($salesModule->id, ['can_view' => true, 'can_create' => false, 'can_edit' => false, 'can_delete' => false]);

        $outsider = User::factory()->create(['email_verified_at' => now()]);
        $outsider->companies()->attach($companyB->id, ['role' => 'admin-company', 'is_active' => true]);

        $this->assertTrue($viewer->can('view', $invoiceA));
        $this->assertFalse($viewer->can('update', $invoiceA));
        $this->assertFalse($outsider->can('view', $invoiceA));
    }

    public function test_reporting_routes_have_verified_middleware_and_enforce_module_access(): void
    {
        $route = app('router')->getRoutes()->getByName('reporting.index');
        $this->assertNotNull($route);
        $this->assertContains('verified', $route->gatherMiddleware());

        $company = Company::create([
            'name' => 'Verified Check Co',
            'slug' => 'verified-check-co',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $withoutModule = User::factory()->create(['email_verified_at' => now()]);
        $withoutModule->companies()->attach($company->id, ['role' => 'employee', 'is_active' => true]);

        $this->actingAs($withoutModule)
            ->get(route('reporting.index'))
            ->assertForbidden();
    }
}
