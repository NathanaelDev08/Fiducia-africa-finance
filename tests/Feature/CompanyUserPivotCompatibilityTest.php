<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\SystemModule;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CompanyUserPivotCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_adds_the_missing_active_column_to_existing_company_memberships(): void
    {
        $company = Company::create([
            'name' => 'Entreprise de test',
            'slug' => 'entreprise-test',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $user = User::factory()->create();

        DB::table('company_user')->insert([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::table('company_user', function (Blueprint $table): void {
            $table->dropColumn('is_active');
        });

        $migration = require database_path('migrations/2026_12_05_130000_repair_company_user_active_column.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumn('company_user', 'is_active'));
        $this->assertTrue((bool) DB::table('company_user')
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->value('is_active'));
    }

    public function test_it_copies_existing_global_module_grants_into_each_company_membership(): void
    {
        $company = Company::create([
            'name' => 'Entreprise avec modules historiques',
            'slug' => 'entreprise-modules-historiques',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $user = User::factory()->create();
        $module = SystemModule::updateOrCreate(
            ['code' => 'accounting'],
            [
                'name' => 'Comptabilité',
                'route' => 'accounting.index',
                'is_active' => true,
                'is_base_module' => false,
                'display_order' => 1,
            ],
        );
        $user->companies()->attach($company->id, ['role' => 'accountant', 'is_active' => true]);
        $user->modules()->attach($module->id, [
            'can_view' => true,
            'can_create' => false,
            'can_edit' => true,
            'can_delete' => false,
        ]);

        $migration = require database_path('migrations/2026_12_22_140000_scope_company_module_permissions.php');
        $migration->up();

        $permissions = json_decode(
            DB::table('company_user')
                ->where('company_id', $company->id)
                ->where('user_id', $user->id)
                ->value('permissions'),
            true,
        );
        $this->assertSame([
            'can_view' => true,
            'can_create' => false,
            'can_edit' => true,
            'can_delete' => false,
        ], $permissions['modules']['accounting']);
    }
}
