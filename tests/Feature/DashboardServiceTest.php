<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Modules\Reporting\Services\AccountingReportService;
use App\Modules\Reporting\Services\DashboardService;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\CustomerPayment;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class DashboardServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_returns_outstanding_invoice_and_receipt_totals(): void
    {
        $company = Company::create([
            'name' => 'Entreprise tableau de bord',
            'slug' => 'entreprise-tableau-de-bord',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $client = Client::create([
            'company_id' => $company->id,
            'code' => 'CLI-DASH-001',
            'name' => 'Client tableau de bord',
        ]);

        SalesInvoice::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'INV-DASH-PENDING',
            'invoice_date' => now()->toDateString(),
            'status' => 'validated',
            'total_ttc' => 150,
            'amount_paid' => 50,
        ]);
        SalesInvoice::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'INV-DASH-PAID',
            'invoice_date' => now()->toDateString(),
            'status' => 'paid',
            'total_ttc' => 75,
            'amount_paid' => 75,
        ]);
        SalesInvoice::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'INV-DASH-CANCELLED',
            'invoice_date' => now()->toDateString(),
            'status' => 'cancelled',
            'total_ttc' => 90,
        ]);
        CustomerPayment::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'PAY-DASH-001',
            'payment_date' => now()->toDateString(),
            'amount' => 50,
        ]);

        $reportService = Mockery::mock(AccountingReportService::class);
        $reportService->shouldReceive('balanceRows')->once()->with($company)->andReturn(collect());

        $overview = (new DashboardService($reportService))->getOverview($company);

        $this->assertSame(1, $overview['metrics']['invoices_pending']);
        $this->assertSame(100.0, $overview['metrics']['invoices_pending_total']);
        $this->assertSame(1, $overview['metrics']['receipts_count']);
        $this->assertSame(50.0, $overview['metrics']['receipts_total']);
        $this->assertContains('INV-DASH-PENDING', array_column($overview['recent_invoices'], 'reference'));
        $this->assertContains('PAY-DASH-001', array_column($overview['recent_receipts'], 'reference'));
    }

    public function test_overview_applies_requested_period_to_invoice_and_receipt_totals(): void
    {
        $company = Company::create([
            'name' => 'Entreprise période tableau',
            'slug' => 'entreprise-periode-tableau',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $client = Client::create([
            'company_id' => $company->id,
            'code' => 'CLI-DASH-PERIOD',
            'name' => 'Client période',
        ]);
        $from = now()->startOfMonth()->toDateString();
        $to = now()->endOfMonth()->toDateString();

        SalesInvoice::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'INV-IN-PERIOD',
            'invoice_date' => now()->startOfMonth()->addDays(2)->toDateString(),
            'status' => 'validated',
            'total_ttc' => 100,
            'amount_paid' => 0,
        ]);
        SalesInvoice::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'INV-OUT-PERIOD',
            'invoice_date' => now()->subMonths(2)->toDateString(),
            'status' => 'validated',
            'total_ttc' => 200,
            'amount_paid' => 0,
        ]);
        CustomerPayment::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'PAY-IN-PERIOD',
            'payment_date' => now()->startOfMonth()->addDays(2)->toDateString(),
            'amount' => 50,
        ]);

        $reportService = Mockery::mock(AccountingReportService::class);
        $reportService->shouldReceive('balanceRows')->once()->with($company)->andReturn(collect());

        $overview = (new DashboardService($reportService))->getOverview($company, $from, $to);

        $this->assertSame(1, $overview['metrics']['invoices_pending']);
        $this->assertSame(100.0, $overview['metrics']['invoices_pending_total']);
        $this->assertSame(1, $overview['metrics']['receipts_count']);
        $this->assertSame(50.0, $overview['metrics']['receipts_total']);
        $this->assertSame(['INV-IN-PERIOD'], array_column($overview['recent_invoices'], 'reference'));
    }
}
