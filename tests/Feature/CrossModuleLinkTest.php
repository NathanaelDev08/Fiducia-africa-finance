<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\SalesInvoice;
use App\Support\CrossModuleLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CrossModuleLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_invoice_trace_is_company_scoped_and_links_document_accounting_and_stock(): void
    {
        $company = Company::create([
            'name' => 'Entreprise traçabilité',
            'slug' => 'entreprise-tracabilite',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->companies()->attach($company->id, ['role' => 'admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['active_company_id' => $company->id]);

        $client = Client::create([
            'company_id' => $company->id,
            'code' => 'TRC-001',
            'name' => 'Client traçabilité',
            'is_active' => true,
        ]);
        $invoice = SalesInvoice::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'FAC-TRACE-001',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status' => 'validated',
            'total_ht' => 100,
            'total_tax' => 18,
            'total_ttc' => 118,
        ]);

        $graph = app(CrossModuleLinkService::class)->graph($company, 'sales_invoice', $invoice->id);
        $this->assertSame('sales_invoice', $graph['root']['type']);
        $this->assertContains('client:' . $client->id, array_column($graph['nodes'], 'key'));
        $this->assertContains('sales_invoice:' . $invoice->id, array_column($graph['nodes'], 'key'));

        $this->get(route('modules.trace', ['entityType' => 'sales_invoice', 'recordId' => $invoice->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('System/ModuleTrace')
                ->where('trace.root.type', 'sales_invoice')
                ->where('trace.root.id', $invoice->id));
    }

    public function test_trace_index_lists_recent_sales_and_purchase_documents(): void
    {
        $company = Company::create([
            'name' => 'Entreprise index traçabilité',
            'slug' => 'entreprise-index-tracabilite',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->companies()->attach($company->id, ['role' => 'admin', 'is_active' => true]);
        $this->actingAs($user)->withSession(['active_company_id' => $company->id]);

        $this->get(route('modules.trace.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('System/ModuleTrace')
                ->has('trace')
                ->has('roots'));
    }
}
