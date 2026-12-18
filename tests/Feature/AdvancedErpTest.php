<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdvancedErpTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->company = Company::create([
            'name' => 'Entreprise avancée',
            'slug' => 'entreprise-avancee',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $this->user = User::factory()->create(['email_verified_at' => now()]);
        $this->user->companies()->attach($this->company->id, [
            'role' => 'admin',
            'is_active' => true,
        ]);
        $salesModule = \App\Models\SystemModule::firstOrCreate(
            ['code' => 'sales'],
            ['name' => 'Ventes', 'description' => 'Ventes', 'icon' => 'shopping-bag', 'is_active' => true]
        );
        $this->user->modules()->syncWithoutDetaching([
            $salesModule->id => ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true],
        ]);
        $this->actingAs($this->user)->withSession(['active_company_id' => $this->company->id]);
    }

    public function test_advanced_operations_page_is_company_scoped(): void
    {
        $this->get(route('advanced.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('System/Advanced')
                ->has('forecast')
                ->has('refunds')
                ->has('approvalRules')
                ->has('delegations')
                ->has('notificationSettings'));
    }

    public function test_offline_sync_is_idempotent(): void
    {
        $payload = [
            'client_batch_id' => 'mobile-batch-001',
            'payload' => [['type' => 'barcode_lookup', 'barcode' => '123']],
        ];
        $this->postJson(route('advanced.mobile.offline-sync'), $payload)
            ->assertOk()
            ->assertJsonPath('status', 'synchronized');
        $this->postJson(route('advanced.mobile.offline-sync'), $payload)
            ->assertOk()
            ->assertJsonPath('status', 'idempotent');
        $this->assertDatabaseCount('erp_offline_sync_batches', 1);
    }

    public function test_credit_refund_rejects_amount_above_credit(): void
    {
        $client = \App\Modules\Sales\Models\Client::create([
            'company_id' => $this->company->id,
            'code' => 'ADV-001',
            'name' => 'Client avancé',
            'is_active' => true,
        ]);
        $invoice = \App\Modules\Sales\Models\SalesInvoice::create([
            'company_id' => $this->company->id,
            'client_id' => $client->id,
            'reference' => 'AVOIR-ADV-001',
            'invoice_date' => now()->toDateString(),
            'status' => 'posted',
            'credit_note_of_id' => null,
            'total_ht' => 800,
            'total_tax' => 0,
            'total_ttc' => 800,
        ]);

        $this->post(route('advanced.refunds.store'), [
            'sales_invoice_id' => $invoice->id,
            'amount' => 801,
            'method' => 'cash',
        ])->assertSessionHas('error');
        $this->assertDatabaseCount('erp_credit_refunds', 0);
    }

    public function test_partial_quotation_conversion_keeps_remaining_quantity(): void
    {
        $client = \App\Modules\Sales\Models\Client::create([
            'company_id' => $this->company->id,
            'code' => 'DEV-ADV-001',
            'name' => 'Client devis',
            'is_active' => true,
        ]);
        $quotation = \App\Modules\Sales\Models\SalesOrder::create([
            'company_id' => $this->company->id,
            'client_id' => $client->id,
            'reference' => 'DEV-ADV-001',
            'order_date' => now()->toDateString(),
            'status' => 'accepted',
            'total_ht' => 100,
            'total_tax' => 18,
            'total_ttc' => 118,
        ]);
        $item = \App\Modules\Sales\Models\SalesOrderItem::create([
            'sales_order_id' => $quotation->id,
            'description' => 'Service',
            'quantity' => 10,
            'unit_price' => 10,
            'tax_rate' => 18,
            'total_ht' => 100,
            'total_tax' => 18,
            'total_ttc' => 118,
            'converted_quantity' => 0,
        ]);

        $this->post(route('sales.orders.convert', $quotation->id), [
            'items' => [['id' => $item->id, 'quantity' => 4]],
        ])->assertSessionHas('success');

        $this->assertSame(4.0, (float) $item->fresh()->converted_quantity);
        $this->assertSame('accepted', $quotation->fresh()->status);
        $invoice = \App\Modules\Sales\Models\SalesInvoice::query()->firstOrFail();
        $this->assertSame(40.0, (float) $invoice->total_ht);
        $this->assertSame(7.0, (float) $invoice->total_tax);
        $this->assertSame(47.0, (float) $invoice->total_ttc);
        $this->assertSame(40.0, (float) $invoice->items()->sum('total_ht'));
        $this->assertSame(7.0, (float) $invoice->items()->sum('total_tax'));
    }

    public function test_sales_and_purchase_invoices_sum_the_rounded_xof_line_amounts(): void
    {
        $client = \App\Modules\Sales\Models\Client::create([
            'company_id' => $this->company->id,
            'code' => 'INV-ROUND-CLI',
            'name' => 'Client arrondi',
            'is_active' => true,
        ]);
        $this->post(route('sales.invoices.store'), [
            'client_id' => $client->id,
            'invoice_date' => '2026-12-18',
            'items' => [
                ['description' => 'Ligne A', 'quantity' => 1, 'unit_price' => 0.60, 'tax_rate' => 0],
                ['description' => 'Ligne B', 'quantity' => 1, 'unit_price' => 0.60, 'tax_rate' => 0],
            ],
        ])->assertSessionHasNoErrors();

        $salesInvoice = \App\Modules\Sales\Models\SalesInvoice::query()->firstOrFail();
        $this->assertSame(2.0, (float) $salesInvoice->total_ht);
        $this->assertSame(2.0, (float) $salesInvoice->total_ttc);
        $this->assertSame(2.0, (float) $salesInvoice->items()->sum('total_ht'));

        $module = \App\Models\SystemModule::firstOrCreate(
            ['code' => 'purchasing'],
            ['name' => 'Achats', 'description' => 'Achats', 'icon' => 'shopping-cart', 'is_active' => true]
        );
        $this->user->modules()->syncWithoutDetaching([
            $module->id => ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true],
        ]);
        $supplier = \App\Modules\Purchasing\Models\Supplier::create([
            'company_id' => $this->company->id,
            'code' => 'INV-ROUND-SUP',
            'name' => 'Fournisseur arrondi',
            'is_active' => true,
        ]);
        $this->post(route('purchasing.invoices.store'), [
            'supplier_id' => $supplier->id,
            'invoice_date' => '2026-12-18',
            'items' => [
                ['description' => 'Ligne A', 'quantity' => 1, 'unit_price' => 0.60, 'tax_rate' => 0],
                ['description' => 'Ligne B', 'quantity' => 1, 'unit_price' => 0.60, 'tax_rate' => 0],
            ],
        ])->assertSessionHasNoErrors();

        $purchaseInvoice = \App\Modules\Purchasing\Models\PurchaseInvoice::query()->firstOrFail();
        $this->assertSame(2.0, (float) $purchaseInvoice->total_ht);
        $this->assertSame(2.0, (float) $purchaseInvoice->total_ttc);
        $this->assertSame(2.0, (float) $purchaseInvoice->items()->sum('total_ht'));
    }

    public function test_refund_posts_a_balanced_accounting_entry(): void
    {
        $chart = \App\Modules\Accounting\Models\ChartAccount::create([
            'company_id' => $this->company->id,
            'name' => 'Plan avancé',
            'slug' => 'plan-avance-' . $this->company->id,
            'is_default' => true,
            'is_active' => true,
        ]);
        \App\Modules\Accounting\Models\Account::create([
            'company_id' => $this->company->id,
            'chart_account_id' => $chart->id,
            'number' => '571000',
            'name' => 'Caisse test',
            'class_number' => 5,
            'type' => 'cash',
            'is_cash_account' => true,
            'is_active' => true,
        ]);
        $client = \App\Modules\Sales\Models\Client::create([
            'company_id' => $this->company->id,
            'code' => 'ADV-CREDIT',
            'name' => 'Client avoir',
            'is_active' => true,
        ]);
        $original = \App\Modules\Sales\Models\SalesInvoice::create([
            'company_id' => $this->company->id,
            'client_id' => $client->id,
            'reference' => 'FAC-ADV-ORIGINAL',
            'invoice_date' => now()->toDateString(),
            'status' => 'posted',
            'total_ht' => 500,
            'total_tax' => 0,
            'total_ttc' => 500,
        ]);
        $credit = \App\Modules\Sales\Models\SalesInvoice::create([
            'company_id' => $this->company->id,
            'client_id' => $client->id,
            'credit_note_of_id' => $original->id,
            'reference' => 'AVOIR-ADV-POSTED',
            'invoice_date' => now()->toDateString(),
            'status' => 'posted',
            'total_ht' => 500,
            'total_tax' => 0,
            'total_ttc' => 500,
        ]);

        $this->post(route('advanced.refunds.store'), [
            'sales_invoice_id' => $credit->id,
            'amount' => 200,
            'method' => 'cash',
        ])->assertSessionHas('success');
        $refund = \Illuminate\Support\Facades\DB::table('erp_credit_refunds')->first();
        $this->post(route('advanced.refunds.post', $refund->id))->assertSessionHas('success');
        $entry = \App\Modules\Accounting\Models\JournalEntry::find(
            \Illuminate\Support\Facades\DB::table('erp_credit_refunds')->where('id', $refund->id)->value('accounting_entry_id')
        );
        $this->assertNotNull($entry);
        $this->assertSame('posted', $entry->status);
        $this->assertSame((float) $entry->total_debit, (float) $entry->total_credit);
    }

    public function test_ofx_statement_parser_creates_debit_and_credit_lines(): void
    {
        $controller = app(\App\Modules\Treasury\Http\Controllers\TreasuryController::class);
        $method = new \ReflectionMethod($controller, 'parseOfx');
        $method->setAccessible(true);
        $lines = $method->invoke($controller, '<OFX><BANKTRANLIST><STMTTRN><DTPOSTED>20261218120000</DTPOSTED><TRNAMT>-125000</TRNAMT><FITID>OFX-1</FITID><NAME>Fournisseur</NAME></STMTTRN><STMTTRN><DTPOSTED>20261219120000</DTPOSTED><TRNAMT>500000</TRNAMT><FITID>OFX-2</FITID><NAME>Client</NAME></STMTTRN></BANKTRANLIST></OFX>');
        $this->assertCount(2, $lines);
        $this->assertSame(125000.0, (float) $lines[0]['debit']);
        $this->assertSame(500000.0, (float) $lines[1]['credit']);

        $qifMethod = new \ReflectionMethod($controller, 'parseQif');
        $qifMethod->setAccessible(true);
        $qifLines = $qifMethod->invoke($controller, "!Type:Bank\nD18/12/2026\nT-12000\nPFOURNISSEUR\n^");
        $this->assertCount(1, $qifLines);
        $this->assertSame(12000.0, (float) $qifLines[0]['debit']);
    }
}
