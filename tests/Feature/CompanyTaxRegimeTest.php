<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Modules\Settings\Http\Controllers\SettingsController;
use App\Services\TenantProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CompanyTaxRegimeTest extends TestCase
{
    use RefreshDatabase;

    private function companyAdminFor(Company $company): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->companies()->attach($company->id, ['role' => 'admin-company', 'is_active' => true]);

        return $user;
    }

    public function test_new_company_stores_the_selected_tax_regime_and_annual_turnover(): void
    {
        $company = app(TenantProvisioningService::class)->createCompany([
            'name' => 'Nouvelle entreprise',
            'tax_regime' => 'micro_entreprise',
            'annual_turnover' => '24000000',
        ]);

        $this->assertSame('micro_entreprise', $company->tax_regime);
        $this->assertSame('24000000.00', $company->annual_turnover);
        $this->assertDatabaseHas('company_tax_regime_history', [
            'company_id' => $company->id,
            'source' => 'creation',
        ]);
    }

    public function test_company_settings_can_update_the_selected_tax_regime_and_annual_turnover(): void
    {
        $company = Company::create([
            'name' => 'Entreprise existante',
            'slug' => 'entreprise-existante',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $admin = $this->companyAdminFor($company);
        $request = Request::create('/parametrage/company/' . $company->id, 'PUT', [
            'name' => $company->name,
            'tax_regime' => 'reel_simplifie',
            'annual_turnover' => '80000000',
        ]);
        $request->attributes->set('company', $company);
        $request->setUserResolver(static fn () => $admin);

        app(SettingsController::class)->updateCompany($request, $company);

        $this->assertDatabaseHas('companies', [
            'id' => $company->id,
            'tax_regime' => 'reel_simplifie',
            'annual_turnover' => 80000000,
        ]);
        $this->assertDatabaseHas('company_tax_regime_history', [
            'company_id' => $company->id,
            'source' => 'manual',
        ]);
    }

    public function test_company_settings_reject_an_unknown_tax_regime_and_negative_turnover(): void
    {
        $company = Company::create([
            'name' => 'Entreprise existante',
            'slug' => 'entreprise-existante',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $admin = $this->companyAdminFor($company);
        $request = Request::create('/parametrage/company/' . $company->id, 'PUT', [
            'name' => $company->name,
            'tax_regime' => 'autre',
            'annual_turnover' => '-1',
        ]);
        $request->attributes->set('company', $company);
        $request->setUserResolver(static fn () => $admin);

        try {
            app(SettingsController::class)->updateCompany($request, $company);
            $this->fail('Invalid tax regime and turnover should not be accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('tax_regime', $exception->errors());
            $this->assertArrayHasKey('annual_turnover', $exception->errors());
        }
    }
}
