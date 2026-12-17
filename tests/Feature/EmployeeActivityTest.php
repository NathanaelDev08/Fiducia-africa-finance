<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Sales\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmployeeActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_member_can_add_and_read_employee_activity_feed(): void
    {
        $company = $this->createCompany('activity-company');
        $employee = $this->createEmployee($company);
        $user = $this->createCompanyAdmin($company);

        $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->post(route('record-activities.store', ['entityType' => 'employee', 'recordId' => $employee->id]), ['body' => 'Entretien effectué.'])
            ->assertRedirect();

        $this->assertDatabaseHas('record_activities', [
            'company_id' => $company->id,
            'entity_type' => 'employee',
            'record_id' => $employee->id,
            'user_id' => $user->id,
            'body' => 'Entretien effectué.',
        ]);

        $this->get(route('record-activities.index', ['entityType' => 'employee', 'recordId' => $employee->id]))
            ->assertOk()
            ->assertJsonPath('activities.0.body', 'Entretien effectué.')
            ->assertJsonPath('activities.0.author', $user->name)
            ->assertJsonPath('can_create', true);
    }

    public function test_user_cannot_add_note_to_an_employee_from_another_company(): void
    {
        $company = $this->createCompany('activity-company');
        $otherCompany = $this->createCompany('other-company');
        $employee = $this->createEmployee($otherCompany);
        $user = $this->createCompanyAdmin($company);

        $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->post(route('record-activities.store', ['entityType' => 'employee', 'recordId' => $employee->id]), ['body' => 'Note privée.'])
            ->assertNotFound();

        $this->assertDatabaseCount('record_activities', 0);
    }

    public function test_notes_can_be_added_to_clients_and_suppliers(): void
    {
        $company = $this->createCompany('partner-activity-company');
        $user = $this->createCompanyAdmin($company);
        $client = Client::create(['company_id' => $company->id, 'code' => 'CLI-01', 'name' => 'Client test']);
        $supplier = Supplier::create(['company_id' => $company->id, 'code' => 'SUP-01', 'name' => 'Fournisseur test']);

        $this->actingAs($user)->withSession(['active_company_id' => $company->id])
            ->post(route('record-activities.store', ['entityType' => 'client', 'recordId' => $client->id]), ['body' => 'Appel client.'])
            ->assertRedirect();
        $this->post(route('record-activities.store', ['entityType' => 'supplier', 'recordId' => $supplier->id]), ['body' => 'Contrat fournisseur.'])
            ->assertRedirect();

        $this->assertDatabaseHas('record_activities', [
            'company_id' => $company->id,
            'entity_type' => 'client',
            'record_id' => $client->id,
            'body' => 'Appel client.',
        ]);
        $this->assertDatabaseHas('record_activities', [
            'company_id' => $company->id,
            'entity_type' => 'supplier',
            'record_id' => $supplier->id,
            'body' => 'Contrat fournisseur.',
        ]);
    }

    private function createCompany(string $slug): Company
    {
        return Company::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
    }

    private function createEmployee(Company $company): Employee
    {
        return Employee::create([
            'company_id' => $company->id,
            'matricule' => 'EMP-'.strtoupper(substr($company->slug, 0, 3)).'-001',
            'first_name' => 'Awa',
            'last_name' => 'Traoré',
            'hire_date' => '2025-01-01',
            'status' => 'active',
        ]);
    }

    private function createCompanyAdmin(Company $company): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']));
        $user->companies()->attach($company->id, ['is_active' => true, 'role' => 'admin']);

        return $user;
    }
}
