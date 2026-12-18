<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\JournalItem;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockLot;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseInvoiceItem;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierPayment;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\CustomerPayment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceItem;
use App\Modules\Sales\Services\SalesAccountingService;
use App\Modules\Treasury\Models\CashTransaction;
use App\Modules\Purchasing\Services\PurchasingAccountingService;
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

    public function test_fifo_sales_consume_oldest_cost_layers_and_credit_restores_the_original_lots(): void
    {
        $company = Company::create([
            'name' => 'Entreprise FIFO',
            'slug' => 'entreprise-fifo',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $stock = StockItem::create([
            'company_id' => $company->id,
            'code' => 'FIFO-001',
            'name' => 'Article FIFO',
            'quantity_on_hand' => 0,
            'unit_cost' => 0,
            'costing_method' => 'fifo',
            'is_active' => true,
        ]);
        $supplier = Supplier::create([
            'company_id' => $company->id,
            'code' => 'FIFO-FOU',
            'name' => 'Fournisseur FIFO',
            'is_active' => true,
        ]);
        $purchase = PurchaseInvoice::create([
            'company_id' => $company->id,
            'supplier_id' => $supplier->id,
            'reference' => 'ACH-FIFO-001',
            'invoice_date' => now()->toDateString(),
            'status' => 'validated',
        ]);

        foreach ([[2, 10, 'LOT-001'], [3, 20, 'LOT-002']] as [$quantity, $unitCost, $lotNumber]) {
            PurchaseInvoiceItem::create([
                'purchase_invoice_id' => $purchase->id,
                'stock_item_id' => $stock->id,
                'description' => $stock->name,
                'quantity' => $quantity,
                'unit_price' => $unitCost,
                'lot_number' => $lotNumber,
                'total_ht' => $quantity * $unitCost,
                'total_tax' => 0,
                'total_ttc' => $quantity * $unitCost,
            ]);
        }

        $client = Client::create([
            'company_id' => $company->id,
            'code' => 'FIFO-CLI',
            'name' => 'Client FIFO',
            'is_active' => true,
        ]);
        $sale = SalesInvoice::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'VTE-FIFO-001',
            'invoice_date' => now()->toDateString(),
            'status' => 'validated',
        ]);
        SalesInvoiceItem::create([
            'sales_invoice_id' => $sale->id,
            'stock_item_id' => $stock->id,
            'description' => $stock->name,
            'quantity' => 3,
            'unit_price' => 30,
            'total_ht' => 90,
            'total_tax' => 0,
            'total_ttc' => 90,
        ]);

        $service = app(ModuleIntegrationService::class);
        $service->receivePurchaseInvoice($purchase);
        $service->issueSalesInvoice($sale);

        $outgoing = StockMovement::query()->where('source_type', SalesInvoice::class)
            ->where('source_id', $sale->id)->orderBy('id')->get();
        $this->assertSame([10.0, 20.0], $outgoing->pluck('unit_cost')->map(fn ($cost) => (float) $cost)->all());
        $this->assertSame([2.0, 1.0], $outgoing->pluck('quantity')->map(fn ($quantity) => (float) $quantity)->all());
        $this->assertSame(2.0, (float) $stock->fresh()->quantity_on_hand);

        $creditNote = SalesInvoice::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'credit_note_of_id' => $sale->id,
            'reference' => 'AVOIR-FIFO-001',
            'invoice_date' => now()->toDateString(),
            'status' => 'draft',
        ]);
        $service->receiveSalesCreditNote($creditNote);

        $this->assertSame(5.0, (float) $stock->fresh()->quantity_on_hand);
        $this->assertSame([2.0, 3.0], StockLot::query()->where('stock_item_id', $stock->id)
            ->orderBy('id')->pluck('quantity')->map(fn ($quantity) => (float) $quantity)->all());

        $service->reverseSalesCreditNote($creditNote);

        $this->assertSame(2.0, (float) $stock->fresh()->quantity_on_hand);
        $this->assertSame([0.0, 2.0], StockLot::query()->where('stock_item_id', $stock->id)
            ->orderBy('id')->pluck('quantity')->map(fn ($quantity) => (float) $quantity)->all());
    }

    public function test_purchase_sale_accounting_and_cash_receipt_complete_in_one_business_flow(): void
    {
        $company = Company::create([
            'name' => 'Entreprise flux complet',
            'slug' => 'entreprise-flux-complet',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $chart = ChartAccount::create([
            'company_id' => $company->id,
            'name' => 'Plan de test',
            'slug' => 'plan-flux-' . $company->id,
            'is_default' => true,
            'is_active' => true,
        ]);
        $expenseAccount = Account::create([
            'company_id' => $company->id,
            'chart_account_id' => $chart->id,
            'number' => '601000',
            'name' => 'Achats stockés',
            'class_number' => 6,
            'type' => 'expense',
        ]);
        $revenueAccount = Account::create([
            'company_id' => $company->id,
            'chart_account_id' => $chart->id,
            'number' => '701000',
            'name' => 'Ventes',
            'class_number' => 7,
            'type' => 'revenue',
        ]);
        $cashAccount = Account::create([
            'company_id' => $company->id,
            'chart_account_id' => $chart->id,
            'number' => '571000',
            'name' => 'Caisse',
            'class_number' => 5,
            'type' => 'cash',
            'is_cash_account' => true,
        ]);
        $stock = StockItem::create([
            'company_id' => $company->id,
            'code' => 'FLOW-001',
            'name' => 'Article complet',
            'quantity_on_hand' => 0,
            'unit_cost' => 0,
            'costing_method' => 'fifo',
            'is_active' => true,
        ]);
        $supplier = Supplier::create([
            'company_id' => $company->id,
            'code' => 'FLOW-FOU',
            'name' => 'Fournisseur complet',
            'is_active' => true,
        ]);
        $purchase = PurchaseInvoice::create([
            'company_id' => $company->id,
            'supplier_id' => $supplier->id,
            'reference' => 'ACH-FLOW-001',
            'invoice_date' => now()->toDateString(),
            'total_ht' => 200,
            'total_tax' => 0,
            'total_ttc' => 200,
        ]);
        PurchaseInvoiceItem::create([
            'purchase_invoice_id' => $purchase->id,
            'account_id' => $expenseAccount->id,
            'stock_item_id' => $stock->id,
            'description' => $stock->name,
            'quantity' => 2,
            'unit_price' => 100,
            'total_ht' => 200,
            'total_tax' => 0,
            'total_ttc' => 200,
        ]);
        $purchaseEntry = app(PurchasingAccountingService::class)->postInvoice($purchase);

        $client = Client::create([
            'company_id' => $company->id,
            'code' => 'FLOW-CLI',
            'name' => 'Client complet',
            'is_active' => true,
        ]);
        $sale = SalesInvoice::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'VTE-FLOW-001',
            'invoice_date' => now()->toDateString(),
            'total_ht' => 400,
            'total_tax' => 0,
            'total_ttc' => 400,
        ]);
        SalesInvoiceItem::create([
            'sales_invoice_id' => $sale->id,
            'account_id' => $revenueAccount->id,
            'stock_item_id' => $stock->id,
            'description' => $stock->name,
            'quantity' => 2,
            'unit_price' => 200,
            'total_ht' => 400,
            'total_tax' => 0,
            'total_ttc' => 400,
        ]);
        $saleEntry = app(SalesAccountingService::class)->postInvoice($sale);

        $payment = CustomerPayment::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'sales_invoice_id' => $sale->id,
            'reference' => 'ENC-FLOW-001',
            'payment_date' => now()->toDateString(),
            'payment_method' => 'cash',
            'amount' => 400,
        ]);
        $paymentEntry = app(SalesAccountingService::class)->postPayment($payment);

        $this->assertSame('posted', $purchaseEntry->fresh()->status);
        $this->assertSame('posted', $saleEntry->fresh()->status);
        $this->assertSame('posted', $paymentEntry->fresh()->status);
        $this->assertSame(0.0, (float) $stock->fresh()->quantity_on_hand);
        $this->assertSame(1, CashTransaction::query()->where('source_type', CustomerPayment::class)
            ->where('source_id', $payment->id)->count());
        $this->assertDatabaseHas('journal_items', [
            'journal_entry_id' => $paymentEntry->id,
            'account_id' => $cashAccount->id,
            'debit' => 400,
        ]);
        $this->assertSame((float) $paymentEntry->total_debit, (float) $paymentEntry->total_credit);
        $this->assertSame(2, JournalItem::query()->where('journal_entry_id', $paymentEntry->id)->count());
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
