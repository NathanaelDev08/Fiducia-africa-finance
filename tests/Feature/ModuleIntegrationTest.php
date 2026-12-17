<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseInvoiceItem;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierPayment;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\CustomerPayment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceItem;
use App\Modules\Treasury\Models\CashTransaction;
use App\Support\ModuleIntegrationService;
use App\Support\DocumentWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModuleIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchase_and_sales_invoices_update_stock_without_duplicates(): void
    {
        $company = Company::create([
            'name' => 'Entreprise intégration',
            'slug' => 'entreprise-integration',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);

        $stock = StockItem::create([
            'company_id' => $company->id,
            'code' => 'ART-001',
            'name' => 'Ordinateur portable',
            'category' => 'Matériel',
            'unit' => 'unité',
            'quantity_on_hand' => 0,
            'unit_cost' => 0,
            'reorder_threshold' => 1,
            'is_active' => true,
        ]);

        $supplier = Supplier::create([
            'company_id' => $company->id,
            'code' => 'FOU-001',
            'name' => 'Fournisseur test',
            'is_active' => true,
        ]);
        $purchase = PurchaseInvoice::create([
            'company_id' => $company->id,
            'supplier_id' => $supplier->id,
            'reference' => 'ACH-TEST-001',
            'invoice_date' => now()->toDateString(),
            'status' => 'validated',
            'total_ht' => 500,
            'total_tax' => 100,
            'total_ttc' => 600,
        ]);
        PurchaseInvoiceItem::create([
            'purchase_invoice_id' => $purchase->id,
            'description' => 'Ordinateur portable',
            'quantity' => 3,
            'unit_price' => 500,
            'tax_rate' => 20,
            'total_ht' => 1500,
            'total_tax' => 300,
            'total_ttc' => 1800,
        ]);

        $service = app(ModuleIntegrationService::class);
        $service->receivePurchaseInvoice($purchase);
        $service->receivePurchaseInvoice($purchase);

        $this->assertSame(3.0, (float) $stock->fresh()->quantity_on_hand);
        $this->assertSame(1, StockMovement::where('source_type', PurchaseInvoice::class)
            ->where('source_id', $purchase->id)->count());

        $client = Client::create([
            'company_id' => $company->id,
            'code' => 'CLI-001',
            'name' => 'Client test',
            'is_active' => true,
        ]);
        $sale = SalesInvoice::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'VTE-TEST-001',
            'invoice_date' => now()->toDateString(),
            'status' => 'validated',
            'total_ht' => 500,
            'total_tax' => 100,
            'total_ttc' => 600,
        ]);
        SalesInvoiceItem::create([
            'sales_invoice_id' => $sale->id,
            'description' => 'Ordinateur portable',
            'quantity' => 1,
            'unit_price' => 500,
            'tax_rate' => 20,
            'total_ht' => 500,
            'total_tax' => 100,
            'total_ttc' => 600,
        ]);

        $service->issueSalesInvoice($sale);
        $service->issueSalesInvoice($sale);

        $this->assertSame(2.0, (float) $stock->fresh()->quantity_on_hand);
        $this->assertSame(1, StockMovement::where('source_type', SalesInvoice::class)
            ->where('source_id', $sale->id)->count());
    }

    public function test_cash_payment_is_recorded_once(): void
    {
        $company = Company::create([
            'name' => 'Entreprise caisse',
            'slug' => 'entreprise-caisse',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $client = Client::create([
            'company_id' => $company->id,
            'code' => 'CLI-002',
            'name' => 'Client caisse',
            'is_active' => true,
        ]);
        $payment = CustomerPayment::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'ENC-TEST-001',
            'payment_date' => now()->toDateString(),
            'payment_method' => 'cash',
            'amount' => 125000,
        ]);

        $service = app(ModuleIntegrationService::class);
        $service->recordCustomerCashPayment($payment);
        $service->recordCustomerCashPayment($payment);

        $this->assertSame(1, CashTransaction::where('source_type', CustomerPayment::class)
            ->where('source_id', $payment->id)->count());
    }

    public function test_invoice_workflow_records_approval_and_cancellation(): void
    {
        $company = Company::create([
            'name' => 'Entreprise workflow',
            'slug' => 'entreprise-workflow',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $user = User::factory()->create();
        $client = Client::create([
            'company_id' => $company->id,
            'code' => 'CLI-003',
            'name' => 'Client workflow',
            'is_active' => true,
        ]);
        $invoice = SalesInvoice::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'VTE-WORKFLOW-001',
            'invoice_date' => now()->toDateString(),
            'status' => 'draft',
            'approval_status' => 'draft',
            'total_ht' => 100,
            'total_tax' => 20,
            'total_ttc' => 120,
        ]);

        $workflow = app(DocumentWorkflowService::class);
        $invoice = $workflow->transition($invoice, 'submit', $user, 'sales_invoice');
        $this->assertSame('pending', $invoice->approval_status);

        $invoice = $workflow->transition($invoice, 'approve', $user, 'sales_invoice');
        $this->assertSame('validated', $invoice->approval_status);

        $invoice = $workflow->transition($invoice, 'cancel', $user, 'sales_invoice', 'Test workflow');
        $this->assertSame('cancelled', $invoice->approval_status);
        $this->assertSame('cancelled', $invoice->status);

        $this->assertDatabaseHas('record_activities', [
            'company_id' => $company->id,
            'user_id' => $user->id,
            'entity_type' => 'sales_invoice',
            'record_id' => $invoice->id,
            'body' => 'Document annulé. Motif : Test workflow',
        ]);
    }
}
