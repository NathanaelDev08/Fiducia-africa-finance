<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\SystemModule;
use App\Models\User;
use App\Modules\Treasury\Models\BankStatement;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalItem;
use App\Modules\Treasury\Models\BankStatementLine;
use App\Modules\Treasury\Models\CashRegister;
use App\Modules\Treasury\Models\CashTransaction;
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

    public function test_bank_reconciliation_checks_matching_uniqueness_and_statement_balance(): void
    {
        [$company, $user] = $this->createTreasuryUser('treasury');
        $chart = ChartAccount::create([
            'company_id' => $company->id,
            'name' => 'Plan bancaire',
            'slug' => 'plan-banque-' . $company->id,
            'is_default' => true,
            'is_active' => true,
        ]);
        $bankAccount = Account::create([
            'company_id' => $company->id,
            'chart_account_id' => $chart->id,
            'number' => '521000',
            'name' => 'Banque',
            'class_number' => 5,
            'type' => 'bank',
        ]);
        $otherAccount = Account::create([
            'company_id' => $company->id,
            'chart_account_id' => $chart->id,
            'number' => '701000',
            'name' => 'Ventes',
            'class_number' => 7,
            'type' => 'revenue',
        ]);
        $journal = Journal::create([
            'company_id' => $company->id,
            'code' => 'BQ',
            'name' => 'Banque',
            'type' => 'bank',
        ]);
        $entry = JournalEntry::create([
            'company_id' => $company->id,
            'journal_id' => $journal->id,
            'entry_date' => '2026-12-15',
            'reference' => 'BQ-TEST-001',
            'status' => 'posted',
            'total_debit' => 50,
            'total_credit' => 50,
        ]);
        $item = JournalItem::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $bankAccount->id,
            'debit' => 50,
            'credit' => 0,
        ]);
        JournalItem::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $otherAccount->id,
            'debit' => 0,
            'credit' => 50,
        ]);

        $statement = BankStatement::create([
            'company_id' => $company->id,
            'account_id' => $bankAccount->id,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'opening_balance' => 100,
            'closing_balance' => 150,
            'status' => 'draft',
        ]);
        $line = $statement->lines()->create([
            'transaction_date' => '2026-12-15',
            'credit' => 50,
            'debit' => 0,
            'status' => 'unmatched',
        ]);
        $duplicateLine = $statement->lines()->create([
            'transaction_date' => '2026-12-15',
            'credit' => 50,
            'debit' => 0,
            'status' => 'unmatched',
        ]);

        $this->actingAs($user)->withSession(['active_company_id' => $company->id]);
        $this->from(route('treasury.index'))
            ->post(route('treasury.lines.match', $line), ['journal_item_id' => $item->id])
            ->assertRedirect(route('treasury.index'));
        $this->assertDatabaseHas('bank_statement_lines', ['id' => $line->id, 'status' => 'matched']);

        $this->from(route('treasury.index'))
            ->post(route('treasury.lines.match', $duplicateLine), ['journal_item_id' => $item->id])
            ->assertRedirect(route('treasury.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('bank_statement_lines', ['id' => $duplicateLine->id, 'status' => 'unmatched']);

        $this->from(route('treasury.index'))
            ->post(route('treasury.reconcile', $statement))
            ->assertRedirect(route('treasury.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('bank_statements', ['id' => $statement->id, 'status' => 'draft']);

        $duplicateLine->delete();
        $this->from(route('treasury.index'))
            ->post(route('treasury.reconcile', $statement))
            ->assertRedirect(route('treasury.index'));
        $this->assertDatabaseHas('bank_statements', ['id' => $statement->id, 'status' => 'reconciled']);
    }

    public function test_cash_session_rejects_transaction_changes_after_balanced_close(): void
    {
        [$company, $user] = $this->createTreasuryUser('cash');
        $register = CashRegister::create([
            'company_id' => $company->id,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'opening_balance' => 100,
            'closing_balance' => 100,
            'status' => 'draft',
        ]);

        $this->actingAs($user)->withSession(['active_company_id' => $company->id]);
        $this->from(route('cash.index'))
            ->post(route('treasury.cash.registers.close', $register), ['closing_balance' => 100])
            ->assertRedirect(route('cash.index'));
        $this->assertDatabaseHas('cash_registers', ['id' => $register->id, 'status' => 'closed']);

        $this->from(route('cash.index'))
            ->post(route('treasury.cash.transactions.store'), [
                'cash_register_id' => $register->id,
                'transaction_date' => '2026-12-15',
                'type' => 'in',
                'amount' => 25,
            ])
            ->assertRedirect(route('cash.index'))
            ->assertSessionHas('error');
        $this->assertSame(0, CashTransaction::query()->where('cash_register_id', $register->id)->count());
    }

    private function createTreasuryUser(string $moduleCode): array
    {
        $company = Company::create([
            'name' => 'Entreprise ' . $moduleCode,
            'slug' => 'entreprise-' . $moduleCode,
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $user = User::factory()->create();
        $user->companies()->attach($company->id, ['role' => 'admin', 'is_active' => true]);
        $module = SystemModule::firstOrCreate(
            ['code' => $moduleCode],
            ['name' => strtoupper($moduleCode), 'is_active' => true],
        );
        $user->modules()->syncWithoutDetaching([
            $module->id => ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true],
        ]);

        return [$company, $user];
    }
}
