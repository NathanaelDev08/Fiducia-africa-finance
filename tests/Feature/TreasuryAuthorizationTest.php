<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\SystemModule;
use App\Models\User;
use App\Modules\Treasury\Models\BankStatement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TreasuryAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_view_only_treasury_member_cannot_mutate_bank_reconciliations(): void
    {
        $company = Company::create([
            'name' => 'Entreprise Trésorerie Test',
            'slug' => 'entreprise-tresorerie-test',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $user = User::create([
            'name' => 'Lecteur trésorerie',
            'email' => 'treasury-reader@example.test',
            'password' => 'password',
        ]);
        $user->companies()->attach($company->id, ['role' => 'reader', 'is_active' => true]);
        $module = SystemModule::firstOrCreate(
            ['code' => 'treasury'],
            ['name' => 'Trésorerie', 'is_active' => true],
        );
        $user->modules()->attach($module->id, [
            'can_view' => true,
            'can_create' => false,
            'can_edit' => false,
            'can_delete' => false,
        ]);
        $statement = BankStatement::create([
            'company_id' => $company->id,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'opening_balance' => 0,
            'closing_balance' => 0,
            'status' => 'draft',
        ]);
        $line = $statement->lines()->create([
            'transaction_date' => '2026-12-15',
            'debit' => 0,
            'credit' => 0,
            'status' => 'unmatched',
        ]);

        $this->actingAs($user)->withSession(['active_company_id' => $company->id]);

        $this->post(route('treasury.store'))->assertForbidden();
        $this->post(route('treasury.import'))->assertForbidden();
        $this->post(route('treasury.lines.store'))->assertForbidden();
        $this->post(route('treasury.lines.match', $line))->assertForbidden();
        $this->post(route('treasury.lines.unmatch', $line))->assertForbidden();
        $this->post(route('treasury.reconcile', $statement))->assertForbidden();
        $this->delete(route('treasury.destroy', $statement))->assertForbidden();
        $this->delete(route('treasury.lines.destroy', $line))->assertForbidden();

        $this->assertDatabaseHas('bank_statements', ['id' => $statement->id, 'status' => 'draft']);
        $this->assertDatabaseHas('bank_statement_lines', ['id' => $line->id, 'status' => 'unmatched']);
    }
}
