<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\AssetCategory;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\PaymentMethod;
use App\Modules\Accounting\Models\Tax;
use App\Modules\Accounting\Models\TaxRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountingOdooWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    private Account $acc411;

    private Account $acc701;

    private Account $acc4431;

    private Account $acc521;

    private Journal $saleJournal;

    private Journal $bankJournal;

    private Tax $vat18;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::create([
            'name' => 'BATI YAO SARL',
            'slug' => 'bati-yao-sarl',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);

        $this->user = User::factory()->create(['email_verified_at' => now()]);
        $this->user->companies()->attach($this->company->id, ['role' => 'admin-company', 'is_active' => true]);
        $accountingModule = \App\Models\SystemModule::firstOrCreate(
            ['code' => 'accounting'],
            ['name' => 'Comptabilité', 'is_active' => true],
        );
        $this->user->modules()->attach($accountingModule->id, [
            'can_view' => true,
            'can_create' => true,
            'can_edit' => true,
            'can_delete' => true,
        ]);

        $chart = ChartAccount::create([
            'company_id' => $this->company->id,
            'name' => 'SYSCOHADA',
            'slug' => 'syscohada',
            'standard' => 'SYSCOHADA',
            'is_active' => true,
        ]);

        $this->acc411 = Account::create([
            'company_id' => $this->company->id,
            'chart_account_id' => $chart->id,
            'number' => '411000',
            'name' => 'Clients',
            'class_number' => 4,
            'type' => 'asset',
            'is_active' => true,
        ]);
        $this->acc701 = Account::create([
            'company_id' => $this->company->id,
            'chart_account_id' => $chart->id,
            'number' => '701000',
            'name' => 'Ventes de marchandises',
            'class_number' => 7,
            'type' => 'revenue',
            'is_active' => true,
        ]);
        $this->acc4431 = Account::create([
            'company_id' => $this->company->id,
            'chart_account_id' => $chart->id,
            'number' => '443100',
            'name' => 'TVA facturée sur ventes',
            'class_number' => 4,
            'type' => 'liability',
            'is_active' => true,
        ]);
        $this->acc521 = Account::create([
            'company_id' => $this->company->id,
            'chart_account_id' => $chart->id,
            'number' => '521000',
            'name' => 'Banques locales',
            'class_number' => 5,
            'type' => 'bank',
            'is_active' => true,
        ]);

        $this->saleJournal = Journal::create([
            'company_id' => $this->company->id,
            'code' => 'VE',
            'name' => 'Journal des Ventes',
            'type' => 'sale',
            'is_active' => true,
        ]);

        $this->bankJournal = Journal::create([
            'company_id' => $this->company->id,
            'code' => 'BQ',
            'name' => 'Journal de Banque',
            'type' => 'bank',
            'default_account_id' => $this->acc521->id,
            'is_active' => true,
        ]);

        $this->vat18 = Tax::create([
            'company_id' => $this->company->id,
            'code' => 'TVA18',
            'name' => 'TVA 18%',
            'type' => 'vat',
            'scope' => 'both',
            'sales_account_id' => $this->acc4431->id,
            'is_active' => true,
        ]);
        TaxRate::create([
            'tax_id' => $this->vat18->id,
            'rate' => 18,
            'effective_from' => now()->startOfYear()->toDateString(),
        ]);
    }

    public function test_journal_workspace_creates_balanced_sale_invoice_and_bank_payment(): void
    {
        $this->actingAs($this->user)->withSession(['active_company_id' => $this->company->id]);

        $this->get(route('accounting.journals.show', $this->saleJournal))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Accounting/JournalWorkspace')
                ->where('journal.code', 'VE'));

        // Saisie d'une facture client dans le journal VE (100 000 HT + 18% TVA = 118 000 TTC)
        $this->post(route('accounting.journals.store-piece', $this->saleJournal), [
            'mode' => 'invoice',
            'entry_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'partner_name' => 'Client Abidjan',
            'partner_account_id' => $this->acc411->id,
            'validate_immediately' => true,
            'lines' => [[
                'description' => 'Vente ciment',
                'account_id' => $this->acc701->id,
                'quantity' => 10,
                'unit_price' => 10000,
                'tax_id' => $this->vat18->id,
            ]],
        ])->assertRedirect();

        $saleEntry = JournalEntry::where('journal_id', $this->saleJournal->id)->firstOrFail();
        $this->assertSame('posted', $saleEntry->status);
        $this->assertEquals(118000.0, (float) $saleEntry->total_debit);
        $this->assertEquals(118000.0, (float) $saleEntry->total_credit);
        $this->assertCount(3, $saleEntry->items);

        // Encaissement dans le journal BQ
        $this->post(route('accounting.journals.store-piece', $this->bankJournal), [
            'mode' => 'payment',
            'entry_date' => now()->toDateString(),
            'operation_type' => 'in',
            'treasury_account_id' => $this->acc521->id,
            'counterpart_account_id' => $this->acc411->id,
            'partner_name' => 'Client Abidjan',
            'amount' => 118000,
            'validate_immediately' => true,
        ])->assertRedirect();

        $bankEntry = JournalEntry::where('journal_id', $this->bankJournal->id)->firstOrFail();
        $this->assertSame('posted', $bankEntry->status);
        $this->assertEquals(118000.0, (float) $bankEntry->total_debit);

        // Filtre des pièces comptables par journal VE
        $this->get(route('accounting.index', ['tab' => 'ecritures', 'journal_id' => $this->saleJournal->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('entries.total', 1)
                ->where('entries.data.0.journal', 'VE'));

        // Page Analyse SYSCOHADA (Bilan, Résultat, Grand livre, Balance générale, Tiers)
        $this->get(route('accounting.analyse'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Accounting/Analyse')
                ->where('trialTotals.debit', 236000)
                ->where('trialTotals.credit', 236000));
    }

    public function test_accounting_settings_crud_for_taxes_asset_categories_and_payment_methods(): void
    {
        $this->actingAs($this->user)->withSession(['active_company_id' => $this->company->id]);

        $this->post(route('accounting.taxes.store'), [
            'code' => 'TVA9',
            'name' => 'TVA Réduite 9%',
            'type' => 'vat',
            'scope' => 'sales',
            'rate' => 9,
            'sales_account_id' => $this->acc4431->id,
        ])->assertRedirect();
        $this->assertTrue(Tax::where('company_id', $this->company->id)->where('code', 'TVA9')->exists());

        $this->post(route('accounting.asset-categories.store'), [
            'code' => 'MATINFO',
            'name' => 'Matériel informatique',
            'depreciation_method' => 'linear',
            'useful_life_months' => 36,
            'journal_id' => $this->saleJournal->id,
        ])->assertRedirect();
        $this->assertTrue(AssetCategory::where('company_id', $this->company->id)->where('code', 'MATINFO')->exists());

        $this->post(route('accounting.payment-methods.store'), [
            'code' => 'OM',
            'name' => 'Orange Money',
            'type' => 'mobile_money',
            'journal_id' => $this->bankJournal->id,
            'account_id' => $this->acc521->id,
        ])->assertRedirect();
        $this->assertTrue(PaymentMethod::where('company_id', $this->company->id)->where('code', 'OM')->exists());

        // Isolation inter-entreprises sur le workspace journal
        $otherCompany = Company::create([
            'name' => 'Autre Entreprise',
            'slug' => 'autre-entreprise',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $otherJournal = Journal::create([
            'company_id' => $otherCompany->id,
            'code' => 'AC',
            'name' => 'Achats Autre',
            'type' => 'purchase',
            'is_active' => true,
        ]);

        $this->get(route('accounting.journals.show', $otherJournal))->assertStatus(403);
    }
}
