<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\System\Services\AlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialAlertServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_upcoming_customer_invoice_is_reported_as_an_actionable_alert(): void
    {
        $company = Company::create([
            'name' => 'Entreprise alertes',
            'slug' => 'entreprise-alertes',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $client = Client::create([
            'company_id' => $company->id,
            'code' => 'ALERT-CLI',
            'name' => 'Client alertes',
        ]);
        $invoice = SalesInvoice::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'ALERT-INV',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(10)->toDateString(),
            'status' => 'validated',
            'total_ttc' => 1000,
            'amount_paid' => 0,
        ]);
        $alerts = app(AlertService::class)->build($company);
        $invoiceAlert = collect($alerts)->firstWhere('key', 'customer-invoice-' . $invoice->id);

        $this->assertNotNull($invoiceAlert);
        $this->assertSame('customer', $invoiceAlert['type']);
        $this->assertSame('medium', $invoiceAlert['severity']);
        $this->assertStringContainsString('à encaisser le', $invoiceAlert['message']);
    }
}
