<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Modules\Tax\Http\Controllers\TaxController;
use App\Modules\Tax\Services\ItsDeclarationPdfData;
use App\Modules\Tax\Services\TaxDeclarationService;
use App\Modules\Tax\Services\FiscalCalendarService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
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

    public function test_monthly_declarations_use_payroll_its_and_respect_vat_regime_applicability(): void
    {
        $company = Company::create([
            'name' => 'Entreprise TCE',
            'slug' => 'entreprise-tce',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'tax_regime' => 'tce',
            'is_active' => true,
        ]);
        $taxId = DB::table('taxes')->insertGetId([
            'company_id' => $company->id,
            'name' => 'TVA 18%',
            'code' => 'TVA_18',
            'type' => 'vat',
            'scope' => 'company',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tax_rates')->insert([
            'tax_id' => $taxId,
            'rate' => 18,
            'effective_from' => '2020-01-01',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $employeeId = DB::table('employees')->insertGetId([
            'company_id' => $company->id,
            'matricule' => 'TCE-001',
            'first_name' => 'Awa',
            'last_name' => 'Test',
            'hire_date' => '2025-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $payRunId = DB::table('pay_runs')->insertGetId([
            'company_id' => $company->id,
            'name' => 'Paie Décembre 2026',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('payslips')->insert([
            'company_id' => $company->id,
            'pay_run_id' => $payRunId,
            'employee_id' => $employeeId,
            'status' => 'calculated',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'base_salary' => 300000,
            'gross_salary' => 300000,
            'total_earnings' => 300000,
            'total_deductions' => 52000,
            'net_salary' => 248000,
            'taxable_income' => 300000,
            'income_tax' => 52000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $request = Request::create('/fiscalite/declarations/generer', 'POST', ['year' => 2026, 'month' => 12]);
        $request->attributes->set('company', $company);
        $request->headers->set('Referer', '/fiscalite');
        app(TaxController::class)->generate($request);

        $this->assertDatabaseHas('tax_declarations', [
            'company_id' => $company->id,
            'type' => 'tax_on_salaries',
            'period' => '2026-12',
            'base_amount' => 300000,
            'tax_amount' => 52000,
            'regime_code' => 'tce',
        ]);
        $this->assertDatabaseMissing('tax_declarations', [
            'company_id' => $company->id,
            'type' => 'vat',
            'period' => '2026-12',
        ]);

        $pageRequest = Request::create('/fiscalite?tab=declarations');
        $pageRequest->attributes->set('company', $company);
        $pageRequest->headers->set('X-Inertia', 'true');
        $props = app(TaxController::class)->index($pageRequest)->toResponse($pageRequest)->getData(true)['props'];
        $itsDeclaration = collect($props['declarations'])->firstWhere('type', 'tax_on_salaries');
        $this->assertSame('Impôt sur les traitements et salaires (ITS)', $itsDeclaration['tax_name']);
        $this->assertEquals(52000.0, $itsDeclaration['tax_amount']);
        $this->assertSame('tce', $props['taxProfile']['regime']);
        $this->assertSame('Entreprenant — Taxe communale (TCE)', $props['taxProfile']['regime_label']);
    }

    public function test_its_declaration_pdf_data_uses_only_the_company_and_selected_month_payroll(): void
    {
        $company = Company::create([
            'name' => 'Demo tenant',
            'slug' => 'demo-tenant',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $employeeId = DB::table('employees')->insertGetId([
            'company_id' => $company->id,
            'matricule' => 'DEMO-001',
            'first_name' => 'Awa',
            'last_name' => 'Test',
            'hire_date' => '2025-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([
            ['period_start' => '2026-12-01', 'gross_salary' => 500000, 'taxable_income' => 450000, 'income_tax' => 25000, 'employer_contributions' => 60000],
            ['period_start' => '2026-11-01', 'gross_salary' => 700000, 'taxable_income' => 650000, 'income_tax' => 40000, 'employer_contributions' => 80000],
        ] as $values) {
            $periodStart = Carbon::parse($values['period_start']);
            $payRunId = DB::table('pay_runs')->insertGetId([
                'company_id' => $company->id,
                'name' => 'Paie ' . $periodStart->format('m/Y'),
                'period_start' => $periodStart->startOfMonth()->toDateString(),
                'period_end' => $periodStart->endOfMonth()->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('payslips')->insert($values + [
                'company_id' => $company->id,
                'pay_run_id' => $payRunId,
                'employee_id' => $employeeId,
                'status' => 'calculated',
                'period_end' => $periodStart->endOfMonth()->toDateString(),
                'base_salary' => $values['gross_salary'],
                'total_earnings' => $values['gross_salary'],
                'total_deductions' => 0,
                'net_salary' => $values['gross_salary'] - $values['income_tax'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $data = app(ItsDeclarationPdfData::class)->build($company, 2026, 12);

        $this->assertSame(1, $data['payrollCount']);
        $this->assertSame(1, $data['employeeCount']);
        $this->assertSame(500000.0, $data['grossPayroll']);
        $this->assertSame(450000.0, $data['taxablePayroll']);
        $this->assertSame(25000.0, $data['incomeTax']);
        $this->assertSame(500000.0, $data['itsFields']['salary_amount']);
        $this->assertSame(450000.0, $data['itsFields']['taxable_total_its']);
        $this->assertSame(25000.0, $data['itsFields']['net_income_tax']);
        $this->assertNull($data['itsFields']['gross_base']);
        $this->assertNull($data['itsFields']['taxable_total_employer']);
        $this->assertNull($data['itsFields']['employer_contributions_total']);
        $this->assertSame(9.2, $data['itsFields']['ce_expat_rate']);
        $this->assertSame(35, $data['itsFields']['forest_rate']);
        $this->assertSame(0.4, $data['itsFields']['apprenticeship_rate']);
        $this->assertSame(0, $data['itsFields']['training_rate']);

        $viewData = $data + [
            'company' => $company,
            'brandLogo' => null,
            'declaration' => (object) ['reference' => 'ITS-2026-12'],
            'contributions' => collect(),
        ];
        $html = view('tax.its-declaration-pdf', $viewData)->render();

        $this->assertStringContainsString('DÉCLARATION DES IMPÔTS SUR LES TRAITEMENTS,', $html);
        $this->assertStringContainsString('03-6 — RÉGULARISATION', $html);
        $this->assertStringContainsString('MONTANT TOTAL À PAYER', $html);
        $this->assertStringContainsString('Retenue d’impôt pour charges de famille', $html);
        $this->assertStringContainsString('9,20%', $html);
        $this->assertStringContainsString('35%', $html);
        $this->assertStringContainsString('0,40%', $html);
        $this->assertStringContainsString('00%', $html);
        $this->assertStringContainsString('0%', $html);
        $this->assertMatchesRegularExpression('/<tr class="total"><td class="num">4<\/td>.*?<td class="amount">0<\/td>/s', $html);
        $this->assertTrue(strpos($html, '03-2 — CONTRIBUTIONS EMPLOYEUR') < strpos($html, '<div class="page-break">'));
        $this->assertStringNotContainsString('À compléter', $html);
        $this->assertStringContainsString('FIDUCIA Africa', $html);

        $pdf = Pdf::loadView('tax.its-declaration-pdf', $viewData)->setPaper('a4', 'portrait')->output();
        $this->assertStringStartsWith('%PDF-', $pdf);
    }

    public function test_its_form_exposes_all_numbered_rubrics_and_persists_only_entered_values(): void
    {
        $company = Company::create([
            'name' => 'Demo tenant',
            'slug' => 'demo-tenant',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $declarationId = DB::table('tax_declarations')->insertGetId([
            'company_id' => $company->id,
            'type' => 'tax_on_salaries',
            'reference' => 'ITS-2026-12',
            'period' => '2026-12',
            'due_date' => '2027-01-15',
            'status' => 'pending',
            'base_amount' => 0,
            'tax_amount' => 0,
            'its_data' => json_encode(['activity' => 'Ancienne activité', 'gross_income_tax' => 500]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(ItsDeclarationPdfData::class);
        $sections = $service->formSections();
        $labels = collect($sections)->flatMap(fn ($section) => collect($section['rows'])->pluck('label'));
        $numberedLabels = $labels
            ->map(fn ($label) => preg_match('/^(\d{1,2}) —/', $label, $matches) ? (int) $matches[1] : null)
            ->filter()
            ->sort()
            ->values()
            ->all();
        $this->assertSame(range(1, 25), $numberedLabels);
        foreach (['1 — Rémunérations versées', '8 — Rémunération totale brute imposable', '17 — TOTAL DES CONTRIBUTIONS À LA CHARGE DE L’EMPLOYEUR', '25 — Régularisation', 'Totaux de la déclaration'] as $label) {
            $this->assertTrue($labels->contains($label), "Missing ITS form label: {$label}");
        }

        $request = Request::create('/fiscalite/declarations/' . $declarationId . '/its', 'PUT', [
            'activity' => '',
            'gross_income_tax' => '12500',
        ]);
        $request->attributes->set('company', $company);
        $response = app(TaxController::class)->updateItsDeclaration($request, $declarationId, $service);

        $this->assertSame('Informations de la déclaration ITS enregistrées.', $response->getSession()->get('success'));
        $saved = json_decode(DB::table('tax_declarations')->where('id', $declarationId)->value('its_data'), true);
        $this->assertArrayNotHasKey('activity', $saved);
        $this->assertSame('12500', $saved['gross_income_tax']);

        $pdfRequest = Request::create('/fiscalite/declarations/' . $declarationId . '/its/imprimer');
        $pdfRequest->attributes->set('company', $company);
        $download = app(TaxController::class)->printItsDeclaration($pdfRequest, $declarationId, $service);
        $this->assertStringContainsString('attachment', $download->headers->get('content-disposition'));
        $this->assertStringContainsString('declaration-its-2026-12.pdf', $download->headers->get('content-disposition'));

        $viewRequest = Request::create('/fiscalite/declarations/' . $declarationId . '/its/voir');
        $viewRequest->attributes->set('company', $company);
        $preview = app(TaxController::class)->viewItsDeclaration($viewRequest, $declarationId, $service);
        $this->assertStringContainsString('inline', $preview->headers->get('content-disposition'));
        $this->assertStringContainsString('declaration-its-2026-12.pdf', $preview->headers->get('content-disposition'));
    }

    public function test_regime_draft_can_be_edited_and_requires_confirmation_before_filing(): void
    {
        $company = Company::create([
            'name' => 'Entreprise RSI',
            'slug' => 'entreprise-rsi',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'tax_regime' => 'reel_simplifie',
            'annual_turnover' => 300_000_000,
            'is_active' => true,
        ]);

        $service = app(TaxDeclarationService::class);
        $draft = $service->generateRegimeDraft($company, 2027);
        $this->assertTrue($draft->is_provisional);
        $this->assertNull($draft->due_date);
        $this->assertNull($draft->declaration_data['estimate']['estimated_tax']);

        $updated = $service->updateRegimeDraft($draft, [
            'turnover' => 300_000_000,
            'taxable_profit' => 10_000_000,
            'activity' => 'other',
            'has_cga' => false,
            'notes' => 'À valider par le comptable.',
        ]);
        $this->assertEquals(3_000_000, $updated->fresh()->declaration_data['estimate']['estimated_tax']);

        $request = Request::create('/fiscalite/declarations/' . $draft->id . '/statut', 'PUT', ['status' => 'filed']);
        $request->attributes->set('company', $company);
        try {
            app(\App\Modules\Tax\Http\Controllers\TaxController::class)->updateStatus($request, $draft->id);
            $this->fail('A provisional declaration must be confirmed before filing.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('confirm_provisional', $exception->errors());
        }

        $confirmedRequest = Request::create('/fiscalite/declarations/' . $draft->id . '/statut', 'PUT', [
            'status' => 'filed',
            'confirm_provisional' => true,
        ]);
        $confirmedRequest->attributes->set('company', $company);
        app(\App\Modules\Tax\Http\Controllers\TaxController::class)->updateStatus($confirmedRequest, $draft->id);

        $this->assertDatabaseHas('tax_declarations', [
            'id' => $draft->id,
            'status' => 'filed',
        ]);
        $this->assertNotNull($draft->fresh()->provisional_confirmed_at);
    }

    public function test_regime_pdf_is_archived_in_tenant_storage(): void
    {
        Storage::fake('local');
        $company = Company::create([
            'name' => 'Entreprise TCE',
            'slug' => 'entreprise-tce',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'tax_regime' => 'tce',
            'annual_turnover' => 4_000_000,
            'is_active' => true,
        ]);
        $declaration = app(TaxDeclarationService::class)->generateRegimeDraft($company, 2027);
        $request = Request::create('/fiscalite/declarations/' . $declaration->id . '/regime/pdf');
        $request->attributes->set('company', $company);

        $response = app(\App\Modules\Tax\Http\Controllers\TaxController::class)
            ->downloadRegimeDeclarationPdf($request, $declaration->id);

        $this->assertStringContainsString('preparation-fiscale-tce-2027-v1.pdf', $response->headers->get('content-disposition'));
        $this->assertDatabaseHas('tax_declaration_documents', [
            'company_id' => $company->id,
            'tax_declaration_id' => $declaration->id,
            'version' => 1,
        ]);
        $this->assertTrue(Storage::disk('local')->exists(
            'companies/' . $company->id . '/tax-declarations/' . $declaration->id . '/preparation-fiscale-tce-2027-v1.pdf'
        ));
    }

    public function test_regime_deadlines_are_marked_provisional_and_generation_is_idempotent(): void
    {
        $company = Company::create([
            'name' => 'Entreprise RNI',
            'slug' => 'entreprise-rni',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'tax_regime' => 'reel_normal',
            'tax_service_center' => 'dge',
            'is_active' => true,
        ]);
        $calendar = app(FiscalCalendarService::class);

        $calendar->generateForCompany($company);
        $firstCount = DB::table('fiscal_deadlines')->where('company_id', $company->id)->count();
        $calendar->generateForCompany($company);
        $secondCount = DB::table('fiscal_deadlines')->where('company_id', $company->id)->count();

        $this->assertGreaterThan(0, $firstCount);
        $this->assertSame($firstCount, $secondCount);
        $this->assertDatabaseHas('fiscal_deadlines', [
            'company_id' => $company->id,
            'is_provisional' => true,
            'source' => config('ivorian_tax.source'),
        ]);
    }

    public function test_non_xof_company_must_confirm_turnover_currency_before_estimation(): void
    {
        $company = Company::create([
            'name' => 'Entreprise devise étrangère',
            'slug' => 'entreprise-devise-etrangere',
            'currency' => 'EUR',
            'timezone' => 'Africa/Abidjan',
            'tax_regime' => 'micro_entreprise',
            'annual_turnover' => 100_000_000,
            'is_active' => true,
        ]);
        $request = Request::create('/fiscalite/declarations/regime', 'POST', ['year' => 2027]);
        $request->attributes->set('company', $company);

        try {
            app(\App\Modules\Tax\Http\Controllers\TaxController::class)->generateRegimeDeclaration($request);
            $this->fail('A non-XOF turnover must be explicitly confirmed before estimation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('confirm_xof_turnover', $exception->errors());
        }
    }
}
