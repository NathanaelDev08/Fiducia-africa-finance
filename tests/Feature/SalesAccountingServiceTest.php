<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\CustomerPayment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceItem;
use App\Modules\Sales\Services\SalesAccountingService;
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
