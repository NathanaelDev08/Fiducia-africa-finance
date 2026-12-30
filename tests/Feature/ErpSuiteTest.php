<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\SystemModule;
use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\FiscalYear;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalItem;
use App\Modules\Hr\Models\Employee;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ErpSuiteTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    private Account $acc411;

    private Account $acc628;

    private Account $acc701;

    private Journal $journal;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin-company', 'guard_name' => 'web']);
        $this->company = Company::create([
            'name' => 'Fiducia Suite Test',
            'slug' => 'fiducia-suite-test',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);

        $this->admin = User::factory()->create(['email_verified_at' => now()]);
        $this->admin->companies()->attach($this->company->id, ['role' => 'admin-company', 'is_active' => true]);

        foreach (['accounting', 'payroll', 'hr', 'sales', 'inventory', 'treasury'] as $code) {
            $module = SystemModule::firstOrCreate(['code' => $code], ['name' => ucfirst($code), 'is_active' => true]);
            $this->admin->modules()->syncWithoutDetaching([
                $module->id => ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true],
            ]);
        }

        $chart = ChartAccount::create([
            'company_id' => $this->company->id,
            'name' => 'SYSCOHADA Suite',
            'slug' => 'syscohada-suite',
            'standard' => 'SYSCOHADA',
            'is_active' => true,
        ]);
        $this->acc411 = Account::create(['company_id' => $this->company->id, 'chart_account_id' => $chart->id, 'number' => '411100', 'name' => 'Clients', 'class_number' => 4, 'type' => 'customer', 'is_active' => true]);
        $this->acc628 = Account::create(['company_id' => $this->company->id, 'chart_account_id' => $chart->id, 'number' => '628000', 'name' => 'Frais télécom', 'class_number' => 6, 'type' => 'expense', 'is_active' => true]);
        $this->acc701 = Account::create(['company_id' => $this->company->id, 'chart_account_id' => $chart->id, 'number' => '701000', 'name' => 'Ventes', 'class_number' => 7, 'type' => 'revenue', 'is_active' => true]);
        $this->journal = Journal::create(['company_id' => $this->company->id, 'code' => 'VT', 'name' => 'Ventes', 'type' => 'sales', 'is_active' => true]);
    }

    public function test_lot1_syscohada_lettering_closing_liasse_analytic_and_fec(): void
    {
        $fy = FiscalYear::create([
            'company_id' => $this->company->id,
            'name' => 'Exercice 2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => 'open',
        ]);

        $entry = JournalEntry::create([
            'company_id' => $this->company->id,
            'journal_id' => $this->journal->id,
            'entry_date' => '2026-06-15',
            'reference' => 'VT-2026-001',
            'description' => 'Vente prestation',
            'status' => 'posted',
            'total_debit' => 100000,
            'total_credit' => 100000,
        ]);
        $itemD = JournalItem::create(['journal_entry_id' => $entry->id, 'account_id' => $this->acc411->id, 'debit' => 100000, 'credit' => 0, 'description' => 'Client']);
        $itemC = JournalItem::create(['journal_entry_id' => $entry->id, 'account_id' => $this->acc701->id, 'debit' => 0, 'credit' => 100000, 'description' => 'Vente']);

        $this->actingAs($this->admin)->withSession(['active_company_id' => $this->company->id]);

        $this->post(route('syscohada.letter'), ['item_ids' => [$itemD->id, $itemC->id], 'code' => 'AA'])
            ->assertRedirect();
        $this->assertSame('AA', $itemD->fresh()->lettering_code);

        $this->post(route('syscohada.cost-centers.store'), ['code' => 'AG1', 'name' => 'Agence Plateau', 'type' => 'branch'])
            ->assertRedirect();
        $ccId = DB::table('cost_centers')->where('company_id', $this->company->id)->value('id');
        $this->post(route('syscohada.analytic.allocate'), ['journal_item_id' => $itemC->id, 'cost_center_id' => $ccId, 'percentage' => 100])
            ->assertRedirect();

        $fec = $this->get(route('syscohada.export.fec'))->assertOk()->streamedContent();
        $this->assertStringContainsString('JournalCode|JournalLib|EcritureNum', $fec);
        $this->assertStringContainsString('VT-2026-001', $fec);

        $this->post(route('syscohada.close-year', $fy->id), ['generate_opening' => true])
            ->assertRedirect();
        $this->assertSame('closed', $fy->fresh()->status);
        $this->assertDatabaseHas('journal_entries', ['company_id' => $this->company->id, 'source_type' => 'fiscal_year_closing']);
    }

    public function test_lot2_payroll_ci_time_loans_stc_and_employee_portal(): void
    {
        $emp = Employee::create([
            'company_id' => $this->company->id,
            'user_id' => $this->admin->id,
            'matricule' => 'EMP-001',
            'first_name' => 'Kouassi',
            'last_name' => 'Yao',
            'email' => $this->admin->email,
            'hire_date' => '2022-01-01',
            'status' => 'active',
        ]);

        $this->actingAs($this->admin)->withSession(['active_company_id' => $this->company->id]);

        $this->post(route('payroll.ci.time.store'), [
            'employee_id' => $emp->id,
            'work_date' => '2026-12-10',
            'hours_worked' => 8,
            'overtime_15' => 3,
        ])->assertRedirect();

        $this->post(route('payroll.ci.time.sync'), ['period' => '2026-12'])->assertRedirect();
        $this->assertDatabaseHas('payroll_variables', ['company_id' => $this->company->id, 'employee_id' => $emp->id]);

        $this->post(route('payroll.ci.loans.store'), [
            'employee_id' => $emp->id,
            'type' => 'advance',
            'principal_amount' => 100000,
            'monthly_deduction' => 50000,
            'start_period' => '2026-12',
            'post_accounting' => true,
        ])->assertRedirect();
        $loanId = DB::table('employee_loans')->where('company_id', $this->company->id)->value('id');
        $this->post(route('payroll.ci.loans.deduct', $loanId), ['period' => '2026-12'])->assertRedirect();
        $this->assertEquals(50000, (float) DB::table('employee_loans')->where('id', $loanId)->value('remaining_balance'));

        $this->post(route('payroll.ci.stc.store'), [
            'employee_id' => $emp->id,
            'termination_date' => '2026-12-31',
            'reason' => 'dismissal',
            'years_of_service' => 6,
            'average_monthly_salary' => 300000,
            'leave_days_remaining' => 15,
        ])->assertRedirect();
        $this->assertDatabaseHas('end_of_contract_settlements', ['company_id' => $this->company->id, 'employee_id' => $emp->id]);

        $this->post(route('employee.portal.leave'), [
            'leave_type' => 'annual',
            'start_date' => '2027-01-10',
            'end_date' => '2027-01-12',
        ])->assertRedirect();
        $this->assertDatabaseHas('leaves', ['company_id' => $this->company->id, 'employee_id' => $emp->id]);
    }

    public function test_lot3_fne_portal_budgets_and_inventory_campaign(): void
    {
        $client = Client::create(['company_id' => $this->company->id, 'code' => 'C-01', 'name' => 'Client Ivoire', 'is_active' => true]);
        $invoice = SalesInvoice::create([
            'company_id' => $this->company->id,
            'client_id' => $client->id,
            'reference' => 'FV-2026-01',
            'invoice_date' => '2026-12-01',
            'status' => 'validated',
            'total_ht' => 100000,
            'total_tax' => 18000,
            'total_ttc' => 118000,
        ]);
        $order = SalesOrder::create([
            'company_id' => $this->company->id,
            'client_id' => $client->id,
            'reference' => 'DEV-2026-01',
            'order_date' => '2026-12-01',
            'status' => 'sent',
            'total_ht' => 50000,
            'total_tax' => 0,
            'total_ttc' => 50000,
        ]);
        $item = StockItem::create([
            'company_id' => $this->company->id,
            'code' => 'ART-01',
            'barcode' => '123456789',
            'name' => 'Carton A4',
            'unit' => 'u',
            'quantity_on_hand' => 10,
            'unit_cost' => 2000,
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)->withSession(['active_company_id' => $this->company->id]);

        $this->post(route('operations.suite.fne.certify', $invoice->id))->assertRedirect();
        $this->assertDatabaseHas('fne_certifications', ['sales_invoice_id' => $invoice->id, 'status' => 'sandbox']);

        $this->post(route('operations.suite.budgets.store'), [
            'fiscal_year' => 2026,
            'name' => 'Télécoms',
            'account_id' => $this->acc628->id,
            'annual_amount' => 500000,
        ])->assertRedirect();

        $this->post(route('operations.suite.campaigns.store'), ['name' => 'Inventaire Annuel'])->assertRedirect();
        $campId = DB::table('inventory_campaigns')->where('company_id', $this->company->id)->value('id');
        $this->post(route('operations.suite.campaigns.count', $campId), ['barcode_or_code' => '123456789', 'counted_qty' => 8])->assertRedirect();
        $this->post(route('operations.suite.campaigns.validate', $campId))->assertRedirect();
        $this->assertEquals(8, (float) $item->fresh()->quantity_on_hand);

        // Portail client public
        $resp = $this->post(route('operations.suite.portal-links.store'), ['entity_type' => 'client', 'entity_id' => $client->id]);
        $portalUrl = $resp->getSession()->get('portal_link');
        $this->assertNotEmpty($portalUrl);
        $token = basename($portalUrl);
        $this->post(route('portal.orders.sign', ['token' => $token, 'orderId' => $order->id]), ['signature_name' => 'DG Client'])->assertRedirect();
        $this->assertSame('accepted', $order->fresh()->status);
    }

    public function test_lot4_cockpit_messages_rules_and_ocr_anomaly_detection(): void
    {
        $this->actingAs($this->admin)->withSession(['active_company_id' => $this->company->id]);

        $this->post(route('pilotage.messages.store'), ['body' => 'Merci de déposer le relevé bancaire', 'entity_type' => 'declaration', 'is_document_request' => true])
            ->assertRedirect();
        $msgId = DB::table('cabinet_messages')->where('company_id', $this->company->id)->value('id');
        $this->post(route('pilotage.messages.resolve', $msgId))->assertRedirect();
        $this->assertNotNull(DB::table('cabinet_messages')->where('id', $msgId)->value('resolved_at'));

        $this->post(route('pilotage.rules.store'), ['name' => 'Orange Télécom', 'keyword' => 'orange', 'target_account_id' => $this->acc628->id])
            ->assertRedirect();

        $this->post(route('pilotage.ocr.analyze'), [
            'raw_text' => "Fournisseur: Orange CI\nFAC-2026-999\nDate: 2026-12-15\nHT: 100000\nTVA: 10000\nTTC: 150000",
        ])->assertRedirect();

        $scan = DB::table('invoice_ocr_scans')->where('company_id', $this->company->id)->first();
        $this->assertNotNull($scan);
        $this->assertStringContainsString('Écart arithmétique', (string) $scan->anomaly_flags);
    }
}
