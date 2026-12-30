<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalItem;
use App\Services\FreeOcrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiAndOcrTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::create([
            'name' => 'Ivoire Tech SARL',
            'slug' => 'ivoire-tech-sarl',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $this->user = User::factory()->create(['email_verified_at' => now()]);
        $this->user->companies()->attach($this->company->id, ['role' => 'admin-company', 'is_active' => true]);

        $chart = ChartAccount::create([
            'company_id' => $this->company->id,
            'name' => 'SYSCOHADA IA',
            'slug' => 'syscohada-ia',
            'standard' => 'SYSCOHADA',
            'is_active' => true,
        ]);
        $bank = Account::create(['company_id' => $this->company->id, 'chart_account_id' => $chart->id, 'number' => '521000', 'name' => 'Banque', 'class_number' => 5, 'type' => 'bank', 'is_active' => true]);
        $cap = Account::create(['company_id' => $this->company->id, 'chart_account_id' => $chart->id, 'number' => '101000', 'name' => 'Capital', 'class_number' => 1, 'type' => 'equity', 'is_active' => true]);
        $journal = Journal::create(['company_id' => $this->company->id, 'code' => 'BQ', 'name' => 'Banque', 'type' => 'bank', 'is_active' => true]);
        $entry = JournalEntry::create([
            'company_id' => $this->company->id,
            'journal_id' => $journal->id,
            'entry_date' => now()->toDateString(),
            'reference' => 'BQ-001',
            'description' => 'Apport initial',
            'status' => 'posted',
            'total_debit' => 750000,
            'total_credit' => 750000,
        ]);
        JournalItem::create(['journal_entry_id' => $entry->id, 'account_id' => $bank->id, 'debit' => 750000, 'credit' => 0, 'description' => 'Banque']);
        JournalItem::create(['journal_entry_id' => $entry->id, 'account_id' => $cap->id, 'debit' => 0, 'credit' => 750000, 'description' => 'Capital']);
    }

    public function test_free_ocr_service_extracts_plain_text_and_supports_ocr_space_fallback(): void
    {
        $ocr = app(FreeOcrService::class);

        $tmp = tempnam(sys_get_temp_dir(), 'ocr-test-');
        file_put_contents($tmp, 'Fournisseur: CIE CI FAC-2026-42 HT: 50000 TVA: 9000 TTC: 59000');
        $res = $ocr->extract($tmp, 'txt');
        unlink($tmp);

        $this->assertSame('plain-text', $res['engine']);
        $this->assertStringContainsString('FAC-2026-42', $res['text']);

        // OCR.space fallback for image when tesseract is absent
        config(['services.ocr.space_api_key' => 'free-test-key']);
        Http::fake([
            'https://api.ocr.space/*' => Http::response([
                'ParsedResults' => [['ParsedText' => 'Fournisseur: SODECI TTC: 25000']],
            ]),
        ]);
        $tmpImg = tempnam(sys_get_temp_dir(), 'ocr-img-');
        file_put_contents($tmpImg, 'fake-image-bytes');
        $resImg = $ocr->extract($tmpImg, 'png');
        unlink($tmpImg);

        $this->assertSame('ocr.space', $resImg['engine']);
        $this->assertStringContainsString('SODECI', $resImg['text']);
    }

    public function test_invoice_ocr_upload_runs_free_ocr_and_detects_anomalies(): void
    {
        $this->actingAs($this->user)->withSession(['active_company_id' => $this->company->id]);

        $file = UploadedFile::fake()->createWithContent(
            'facture_orange.txt',
            "Fournisseur: Orange CI\nFAC-2026-77\nDate: 2026-12-20\nHT: 100000\nTVA: 18000\nTTC: 150000",
        );

        $this->post(route('pilotage.ocr.analyze'), ['file' => $file])->assertRedirect();

        $scan = DB::table('invoice_ocr_scans')->where('company_id', $this->company->id)->first();
        $this->assertNotNull($scan);
        $this->assertSame('ocr:plain-text', $scan->status);
        $this->assertSame('FAC-2026-77', $scan->extracted_reference);
        $this->assertStringContainsString('Écart arithmétique', (string) $scan->anomaly_flags);
    }

    public function test_ai_chat_local_grounded_uses_real_company_data_and_isolates_tenants(): void
    {
        $otherCompany = Company::create([
            'name' => 'Autre Tenant',
            'slug' => 'autre-tenant-ai',
            'currency' => 'EUR',
            'timezone' => 'Europe/Paris',
            'is_active' => true,
        ]);
        DB::table('ai_chat_messages')->insert([
            'company_id' => $otherCompany->id,
            'user_id' => $this->user->id,
            'role' => 'user',
            'content' => 'SECRET OTHER TENANT',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        config([
            'services.ai.provider' => 'auto',
            'services.ai.gemini_key' => null,
            'services.ai.groq_key' => null,
            'services.ai.api_url' => null,
        ]);

        $this->actingAs($this->user)
            ->withSession(['active_company_id' => $this->company->id])
            ->postJson(route('ai.send'), ['message' => 'Quelle est ma trésorerie actuelle ?'])
            ->assertOk()
            ->assertJsonPath('assistant_message.provider', 'local-grounded')
            ->assertJson(fn ($json) => $json
                ->where('assistant_message.content', fn (string $content) => str_contains($content, '750 000'))
                ->etc());

        $history = $this->getJson(route('ai.history'))->assertOk()->json('messages');
        $this->assertCount(2, $history);
        $this->assertStringNotContainsString('SECRET OTHER TENANT', json_encode($history));
    }

    public function test_ai_chat_calls_gemini_when_free_api_key_is_configured(): void
    {
        config([
            'services.ai.provider' => 'gemini',
            'services.ai.gemini_key' => 'test-gemini-key',
            'services.ai.gemini_model' => 'gemini-2.5-flash',
        ]);
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => 'Votre trésorerie est solide à 750 000 XOF.']],
                    ],
                ]],
            ]),
        ]);

        $this->actingAs($this->user)
            ->withSession(['active_company_id' => $this->company->id])
            ->postJson(route('ai.send'), ['message' => 'Analyse ma trésorerie'])
            ->assertOk()
            ->assertJsonPath('assistant_message.provider', 'gemini')
            ->assertJsonPath('assistant_message.content', 'Votre trésorerie est solide à 750 000 XOF.');
    }

    public function test_ai_chat_calls_groq_when_free_api_key_is_configured(): void
    {
        config([
            'services.ai.provider' => 'groq',
            'services.ai.groq_key' => 'test-groq-key',
            'services.ai.groq_model' => 'llama-3.3-70b-versatile',
        ]);
        Http::fake([
            'https://api.groq.com/*' => Http::response([
                'choices' => [[
                    'message' => ['content' => 'Réponse Groq SYSCOHADA validée.'],
                ]],
            ]),
        ]);

        $this->actingAs($this->user)
            ->withSession(['active_company_id' => $this->company->id])
            ->postJson(route('ai.send'), ['message' => 'Donne un conseil SYSCOHADA'])
            ->assertOk()
            ->assertJsonPath('assistant_message.provider', 'groq')
            ->assertJsonPath('assistant_message.content', 'Réponse Groq SYSCOHADA validée.');
    }

    public function test_ai_chat_filters_information_and_actions_by_user_permissions(): void
    {
        $limitedUser = User::factory()->create(['email_verified_at' => now()]);
        $limitedUser->companies()->attach($this->company->id, [
            'role' => 'reader',
            'is_active' => true,
        ]);

        $salesModule = \App\Models\SystemModule::firstOrCreate(
            ['code' => 'sales'],
            ['name' => 'Ventes', 'is_active' => true],
        );
        $limitedUser->modules()->attach($salesModule->id, [
            'can_view' => true,
            'can_create' => false,
            'can_edit' => false,
            'can_delete' => false,
        ]);

        $treasuryResponse = $this->actingAs($limitedUser)
            ->withSession(['active_company_id' => $this->company->id])
            ->postJson(route('ai.send'), ['message' => 'Donne moi la trésorerie'])
            ->assertOk();

        $treasuryContent = (string) $treasuryResponse->json('assistant_message.content');
        $this->assertStringContainsString('droits d’accès', $treasuryContent);
        $this->assertStringNotContainsString('750', $treasuryContent);

        $salesResponse = $this->actingAs($limitedUser)
            ->withSession(['active_company_id' => $this->company->id])
            ->postJson(route('ai.send'), ['message' => 'Donne moi les ventes et factures clients'])
            ->assertOk();

        $salesContent = (string) $salesResponse->json('assistant_message.content');
        $this->assertStringContainsString('Créances clients', $salesContent);

        $actions = collect($treasuryResponse->json('assistant_message.actions', []));
        $this->assertTrue($actions->every(fn ($a) => ($a['type'] ?? '') !== 'execute'));

        // L'utilisateur limité ne peut pas lancer sync_overtime ni refresh_forecast
        $this->actingAs($limitedUser)
            ->withSession(['active_company_id' => $this->company->id])
            ->postJson(route('ai.action'), ['action' => 'sync_overtime'])
            ->assertStatus(403);

        $this->actingAs($limitedUser)
            ->withSession(['active_company_id' => $this->company->id])
            ->postJson(route('ai.action'), ['action' => 'refresh_forecast'])
            ->assertStatus(403);

        // L'admin entreprise autorisé peut exécuter refresh_forecast
        $this->actingAs($this->user)
            ->withSession(['active_company_id' => $this->company->id])
            ->postJson(route('ai.action'), ['action' => 'refresh_forecast'])
            ->assertOk()
            ->assertJsonPath('ok', true);

        // Un utilisateur avec payroll can_edit peut exécuter sync_overtime
        $payrollModule = \App\Models\SystemModule::firstOrCreate(
            ['code' => 'payroll'],
            ['name' => 'Paie', 'is_active' => true],
        );
        $limitedUser->modules()->attach($payrollModule->id, [
            'can_view' => true,
            'can_create' => true,
            'can_edit' => true,
            'can_delete' => false,
        ]);

        $this->actingAs($limitedUser)
            ->withSession(['active_company_id' => $this->company->id])
            ->postJson(route('ai.action'), ['action' => 'sync_overtime'])
            ->assertOk()
            ->assertJsonPath('ok', true);
    }
}
