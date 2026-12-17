<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\SystemModule;
use App\Models\User;
use App\Modules\Sales\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ModuleActionPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_actions_require_the_matching_crud_permission(): void
    {
        $company = Company::create([
            'name' => 'Entreprise permissions',
            'slug' => 'entreprise-permissions',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $user = User::factory()->create();
        $user->companies()->attach($company->id, ['role' => 'reader', 'is_active' => true]);
        $module = SystemModule::firstOrCreate(
            ['code' => 'sales'],
            ['name' => 'Ventes', 'is_active' => true],
        );
        $user->modules()->attach($module->id, [
            'can_view' => true,
            'can_create' => false,
            'can_edit' => false,
            'can_delete' => false,
        ]);

        $this->actingAs($user)->withSession(['active_company_id' => $company->id]);

        $this->get(route('sales.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('modulePermissions.sales.can_view', true)
                ->where('modulePermissions.sales.can_create', false)
                ->where('modulePermissions.sales.can_edit', false)
                ->where('modulePermissions.sales.can_delete', false));

        $this->post(route('sales.clients.store'), ['code' => 'CLI-001', 'name' => 'Client créé'])
            ->assertForbidden();
        $this->assertDatabaseMissing('clients', ['company_id' => $company->id, 'code' => 'CLI-001']);

        $client = Client::create([
            'company_id' => $company->id,
            'code' => 'CLI-EXISTANT',
            'name' => 'Nom initial',
        ]);
        $this->put(route('sales.clients.update', $client), [
            'code' => $client->code,
            'name' => 'Nom modifié',
        ])->assertForbidden();
        $this->delete(route('sales.clients.destroy', $client))->assertForbidden();
        $this->assertDatabaseHas('clients', ['id' => $client->id, 'name' => 'Nom initial']);

        $user->modules()->updateExistingPivot($module->id, ['can_create' => true]);
        $this->post(route('sales.clients.store'), ['code' => 'CLI-001', 'name' => 'Client créé'])
            ->assertRedirect();
        $this->assertDatabaseHas('clients', ['company_id' => $company->id, 'code' => 'CLI-001']);

        $this->put(route('sales.clients.update', $client), [
            'code' => $client->code,
            'name' => 'Toujours interdit',
        ])->assertForbidden();

        $user->modules()->updateExistingPivot($module->id, ['can_edit' => true]);
        $this->put(route('sales.clients.update', $client), [
            'code' => $client->code,
            'name' => 'Nom modifié',
        ])->assertRedirect();
        $this->assertDatabaseHas('clients', ['id' => $client->id, 'name' => 'Nom modifié']);

        $this->delete(route('sales.clients.destroy', $client))->assertForbidden();
        $user->modules()->updateExistingPivot($module->id, ['can_delete' => true]);
        $this->delete(route('sales.clients.destroy', $client))->assertRedirect();
        $this->assertDatabaseMissing('clients', ['id' => $client->id]);
    }
}
