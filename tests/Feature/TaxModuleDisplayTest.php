<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Modules\Tax\Http\Controllers\TaxController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TaxModuleDisplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_tax_page_reads_period_and_due_date_columns_from_current_schema(): void
    {
        $company = Company::create([
            'name' => 'Demo tenant',
            'slug' => 'demo-tenant',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);

        DB::table('tax_declarations')->insert([
            'company_id' => $company->id,
            'type' => 'vat',
            'reference' => 'DEMO-TAX-001',
            'period' => '2026-11',
            'due_date' => '2026-12-15',
            'status' => 'pending',
            'base_amount' => 850000,
            'tax_amount' => 108000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('fiscal_deadlines')->insert([
            'company_id' => $company->id,
            'type' => 'vat',
            'name' => 'Déclaration TVA [DÉMO]',
            'due_date' => '2026-12-15',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $request = Request::create('/fiscalite');
        $request->attributes->set('company', $company);
        $request->headers->set('X-Inertia', 'true');

        $response = app(TaxController::class)->index($request)->toResponse($request);
        $props = $response->getData(true)['props'];

        $this->assertSame(2026, $props['declarations'][0]['year']);
        $this->assertSame(11, $props['declarations'][0]['month']);
        $this->assertSame('Déclaration TVA', $props['declarations'][0]['tax_name']);
        $this->assertSame('2026-12-15', $props['deadlines'][0]['deadline_date']);
    }
}
