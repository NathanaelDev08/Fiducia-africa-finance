<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalItem;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\CustomerPayment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceItem;
use App\Modules\Sales\Services\SalesAccountingService;
use App\Support\DocumentWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesAccountingServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_posting_an_invoice_creates_the_client_account_on_the_company_chart(): void
    {
        [$company, $chart, $client] = $this->createCompanyChartAndClient();
        $revenueAccount = Account::create([
            'company_id' => $company->id,
            'chart_account_id' => $chart->id,
            'number' => '701000',
            'name' => 'Ventes de marchandises',
            'class_number' => 7,
            'type' => 'revenue',
        ]);
        $invoice = SalesInvoice::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'INV-TEST-001',
            'invoice_date' => now()->toDateString(),
            'total_ht' => 100,
            'total_tax' => 0,
            'total_ttc' => 100,
        ]);
        SalesInvoiceItem::create([
            'sales_invoice_id' => $invoice->id,
            'account_id' => $revenueAccount->id,
            'description' => 'Prestation de test',
            'quantity' => 1,
            'unit_price' => 100,
            'tax_rate' => 0,
            'total_ht' => 100,
            'total_tax' => 0,
            'total_ttc' => 100,
        ]);

        $entry = (new SalesAccountingService())->postInvoice($invoice->fresh());

        $this->assertDatabaseHas('accounts', [
            'company_id' => $company->id,
            'chart_account_id' => $chart->id,
            'number' => '411' . str_pad((string) $client->id, 5, '0', STR_PAD_LEFT),
            'type' => 'customer',
        ]);
        $this->assertSame('posted', $entry->fresh()->status);
    }

    public function test_posting_a_customer_payment_creates_the_client_account_on_the_company_chart(): void
    {
        [$company, $chart, $client] = $this->createCompanyChartAndClient();
        Account::create([
            'company_id' => $company->id,
            'chart_account_id' => $chart->id,
            'number' => '521000',
            'name' => 'Banque',
            'class_number' => 5,
            'type' => 'bank',
        ]);
        $payment = CustomerPayment::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'PAY-TEST-001',
            'payment_date' => now()->toDateString(),
            'amount' => 50,
        ]);

        $entry = (new SalesAccountingService())->postPayment($payment->fresh());

        $this->assertDatabaseHas('accounts', [
            'company_id' => $company->id,
            'chart_account_id' => $chart->id,
            'number' => '411' . str_pad((string) $client->id, 5, '0', STR_PAD_LEFT),
            'type' => 'customer',
        ]);
        $this->assertSame('posted', $entry->fresh()->status);
    }

    public function test_sales_credit_note_posts_the_exact_opposite_debit_and_credit(): void
    {
        [$company, $chart, $client] = $this->createCompanyChartAndClient();
        $revenue = Account::create([
            'company_id' => $company->id,
            'chart_account_id' => $chart->id,
            'number' => '701100',
            'name' => 'Ventes',
            'class_number' => 7,
            'type' => 'revenue',
        ]);
        $original = SalesInvoice::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'INV-CREDIT-001',
            'invoice_date' => now()->toDateString(),
            'total_ht' => 100,
            'total_tax' => 0,
            'total_ttc' => 100,
        ]);
        SalesInvoiceItem::create([
            'sales_invoice_id' => $original->id,
            'account_id' => $revenue->id,
            'description' => 'Vente',
            'quantity' => 1,
            'unit_price' => 100,
            'tax_rate' => 0,
            'total_ht' => 100,
            'total_tax' => 0,
            'total_ttc' => 100,
        ]);

        $service = new SalesAccountingService();
        $originalEntry = $service->postInvoice($original);
        $creditNote = SalesInvoice::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'credit_note_of_id' => $original->id,
            'reference' => 'CRN-CREDIT-001',
            'invoice_date' => now()->toDateString(),
            'total_ht' => 100,
            'total_tax' => 0,
            'total_ttc' => 100,
        ]);
        SalesInvoiceItem::create([
            'sales_invoice_id' => $creditNote->id,
            'account_id' => $revenue->id,
            'description' => 'Avoir de vente',
            'quantity' => 1,
            'unit_price' => 100,
            'tax_rate' => 0,
            'total_ht' => 100,
            'total_tax' => 0,
            'total_ttc' => 100,
        ]);

        $creditEntry = $service->postInvoice($creditNote);
        $originalLines = $originalEntry->items()->get()->keyBy('account_id');
        $creditLines = $creditEntry->items()->get()->keyBy('account_id');
        foreach ($originalLines as $accountId => $line) {
            $this->assertSame((float) $line->debit, (float) $creditLines[$accountId]->credit);
            $this->assertSame((float) $line->credit, (float) $creditLines[$accountId]->debit);
        }
        $this->assertSame('posted', $creditEntry->status);
    }

    public function test_cancelling_a_posted_invoice_creates_one_balanced_reversal(): void
    {
        [$company, $chart, $client] = $this->createCompanyChartAndClient();
        $revenue = Account::create([
            'company_id' => $company->id,
            'chart_account_id' => $chart->id,
            'number' => '701200',
            'name' => 'Ventes',
            'class_number' => 7,
            'type' => 'revenue',
        ]);
        $invoice = SalesInvoice::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'INV-REVERSE-001',
            'invoice_date' => now()->toDateString(),
            'total_ht' => 200,
            'total_tax' => 0,
            'total_ttc' => 200,
        ]);
        SalesInvoiceItem::create([
            'sales_invoice_id' => $invoice->id,
            'account_id' => $revenue->id,
            'description' => 'Vente',
            'quantity' => 1,
            'unit_price' => 200,
            'tax_rate' => 0,
            'total_ht' => 200,
            'total_tax' => 0,
            'total_ttc' => 200,
        ]);
        $entry = (new SalesAccountingService())->postInvoice($invoice);

        app(DocumentWorkflowService::class)->transition(
            $invoice->fresh(),
            'cancel',
            User::factory()->create(),
            'sales_invoice',
            'Test extourne'
        );

        $reversal = JournalEntry::query()->where('reversal_of_id', $entry->id)->with('items')->firstOrFail();
        $this->assertSame('posted', $reversal->status);
        $this->assertSame((float) $entry->total_debit, (float) $reversal->total_credit);
        $this->assertSame((float) $entry->total_credit, (float) $reversal->total_debit);
        $this->assertSame(1, JournalEntry::query()->where('reversal_of_id', $entry->id)->count());

        $this->expectException(\RuntimeException::class);
        app(DocumentWorkflowService::class)->transition(
            $invoice->fresh(),
            'cancel',
            User::factory()->create(),
            'sales_invoice',
            'Double clic'
        );
    }

    private function createCompanyChartAndClient(): array
    {
        $company = Company::create([
            'name' => 'Entreprise de test',
            'slug' => 'entreprise-test-' . uniqid(),
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $chart = ChartAccount::create([
            'company_id' => $company->id,
            'name' => 'Plan SYSCOHADA',
            'slug' => 'syscohada',
            'is_default' => true,
            'is_active' => true,
        ]);
        $client = Client::create([
            'company_id' => $company->id,
            'code' => 'CLI-TEST-' . uniqid(),
            'name' => 'Client de test',
        ]);

        return [$company, $chart, $client];
    }
}
