<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\SystemModule;
use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GrandLivreTest extends TestCase
{
    use RefreshDatabase;

    public function test_grand_livre_displays_opening_balance_movements_running_balance_and_exports_csv(): void
    {
        Role::firstOrCreate(['name' => 'admin-company', 'guard_name' => 'web']);
        $accountingModule = SystemModule::firstOrCreate(
            ['code' => 'accounting'],
            ['name' => 'Comptabilité', 'is_active' => true],
        );

        $company = Company::create([
            'name' => 'Société Grand Livre',
            'slug' => 'societe-grand-livre',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $otherCompany = Company::create([
            'name' => 'Autre Société GL',
            'slug' => 'autre-societe-gl',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->companies()->attach($company->id, ['role' => 'admin-company', 'is_active' => true]);
        $user->modules()->attach($accountingModule->id, ['can_view' => true, 'can_edit' => true, 'can_create' => true, 'can_delete' => false]);

        $chart = ChartAccount::create([
            'company_id' => $company->id,
            'name' => 'SYSCOHADA GL',
            'slug' => 'syscohada-gl',
            'standard' => 'SYSCOHADA',
            'is_active' => true,
        ]);
        $bank = Account::create([
            'company_id' => $company->id,
            'chart_account_id' => $chart->id,
            'number' => '521000',
            'name' => 'Banque locale',
            'class_number' => 5,
            'type' => 'asset',
            'is_active' => true,
        ]);
        $otherChart = ChartAccount::create([
            'company_id' => $otherCompany->id,
            'name' => 'SYSCOHADA Other',
            'slug' => 'syscohada-other-gl',
            'standard' => 'SYSCOHADA',
            'is_active' => true,
        ]);
        $otherAccount = Account::create([
            'company_id' => $otherCompany->id,
            'chart_account_id' => $otherChart->id,
            'number' => '521000',
            'name' => 'Banque autre',
            'class_number' => 5,
            'type' => 'asset',
            'is_active' => true,
        ]);

        $journal = Journal::create([
            'company_id' => $company->id,
            'code' => 'BQ',
            'name' => 'Banque',
            'type' => 'bank',
            'is_active' => true,
        ]);

        // Mouvement avant date_from (solde à nouveau = +1000)
        $entryOpening = JournalEntry::create([
            'company_id' => $company->id,
            'journal_id' => $journal->id,
            'entry_date' => '2026-11-15',
            'reference' => 'BQ-2026-0001',
            'description' => 'Apport initial',
            'status' => 'posted',
            'total_debit' => 1000,
            'total_credit' => 1000,
        ]);
        JournalItem::create([
            'journal_entry_id' => $entryOpening->id,
            'account_id' => $bank->id,
            'debit' => 1000,
            'credit' => 0,
            'description' => 'Apport initial',
        ]);

        // Mouvements dans la période (débit 500 -> solde 1500, crédit 200 -> solde 1300)
        $entryPeriod = JournalEntry::create([
            'company_id' => $company->id,
            'journal_id' => $journal->id,
            'entry_date' => '2026-12-05',
            'reference' => 'BQ-2026-0002',
            'description' => '=CMD() Paiement client',
            'status' => 'posted',
            'total_debit' => 500,
            'total_credit' => 200,
        ]);
        JournalItem::create([
            'journal_entry_id' => $entryPeriod->id,
            'account_id' => $bank->id,
            'debit' => 500,
            'credit' => 0,
            'description' => '=SUM(A1:A2)',
        ]);
        JournalItem::create([
            'journal_entry_id' => $entryPeriod->id,
            'account_id' => $bank->id,
            'debit' => 0,
            'credit' => 200,
            'description' => 'Frais bancaires',
        ]);

        // Brouillon exclu par défaut
        $entryDraft = JournalEntry::create([
            'company_id' => $company->id,
            'journal_id' => $journal->id,
            'entry_date' => '2026-12-10',
            'reference' => 'BQ-DRAFT',
            'description' => 'Brouillon',
            'status' => 'draft',
            'total_debit' => 999,
            'total_credit' => 0,
        ]);
        JournalItem::create([
            'journal_entry_id' => $entryDraft->id,
            'account_id' => $bank->id,
            'debit' => 999,
            'credit' => 0,
            'description' => 'Brouillon',
        ]);

        $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->get(route('accounting.grand-livre', [
                'account_id' => $bank->id,
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-31',
                'status' => 'posted',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Accounting/GrandLivre')
                ->where('summary.accounts_count', 1)
                ->where('summary.movements_count', 2)
                ->where('summary.opening_balance', 1000)
                ->where('summary.total_debit', 500)
                ->where('summary.total_credit', 200)
                ->where('summary.closing_balance', 1300)
                ->where('ledgerAccounts.0.movements.0.running_balance', 1500)
                ->where('ledgerAccounts.0.movements.1.running_balance', 1300));

        // CSV neutralise les formules (=SUM -> '=SUM)
        $csvResponse = $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->get(route('accounting.grand-livre', [
                'account_id' => $bank->id,
                'date_from' => '2026-12-01',
                'date_to' => '2026-12-31',
                'export' => 'csv',
            ]));
        $csvResponse->assertOk();
        $csv = $csvResponse->streamedContent();
        $this->assertStringContainsString("'=SUM(A1:A2)", $csv);
        $this->assertStringContainsString('SOLDE-OUV', $csv);

        // Isolation inter-entreprises : account_id d'une autre entreprise => 404
        $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->get(route('accounting.grand-livre', ['account_id' => $otherAccount->id]))
            ->assertNotFound();
    }
}
