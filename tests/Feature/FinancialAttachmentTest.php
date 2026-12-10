<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\SystemModule;
use App\Models\User;
use App\Modules\Sales\Models\Client;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FinancialAttachmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_financial_attachments_are_private_and_scoped_to_the_active_company(): void
    {
        Storage::fake('financial_documents');
        $company = $this->createCompany('att-company-one');
        $client = Client::create(['company_id' => $company->id, 'code' => 'ATT-CLI-1', 'name' => 'Client 1']);
        $invoice = SalesInvoice::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'reference' => 'ATT-INV-1',
            'invoice_date' => now()->toDateString(),
            'status' => 'validated',
            'total_ttc' => 100,
        ]);
        $otherCompany = $this->createCompany('att-company-two');
        $otherClient = Client::create(['company_id' => $otherCompany->id, 'code' => 'ATT-CLI-2', 'name' => 'Client 2']);
        $otherInvoice = SalesInvoice::create([
            'company_id' => $otherCompany->id,
            'client_id' => $otherClient->id,
            'reference' => 'ATT-INV-2',
            'invoice_date' => now()->toDateString(),
            'status' => 'validated',
            'total_ttc' => 200,
        ]);

        $user = User::create(['name' => 'Gestionnaire', 'email' => 'attachments@example.test', 'password' => 'password']);
        $user->companies()->attach($company->id, ['role' => 'admin', 'is_active' => true]);
        $module = SystemModule::firstOrCreate(
            ['code' => 'sales'],
            ['name' => 'Ventes', 'is_active' => true],
        );
        $user->modules()->attach($module->id, [
            'can_view' => true,
            'can_create' => true,
            'can_edit' => false,
            'can_delete' => false,
        ]);

        $this->actingAs($user)->withSession(['active_company_id' => $company->id])
            ->post(route('documents.attachments.store'), [
                'entity_type' => 'sale_invoice',
                'record_id' => $invoice->id,
                'file' => UploadedFile::fake()->create('preuve.pdf', 12, 'application/pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('financial_attachments', [
            'company_id' => $company->id,
            'entity_type' => 'sale_invoice',
            'record_id' => $invoice->id,
            'original_name' => 'preuve.pdf',
        ]);
        $attachmentId = (int) \Illuminate\Support\Facades\DB::table('financial_attachments')->value('id');
        $this->get(route('documents.attachments.download', $attachmentId))->assertDownload('preuve.pdf');

        $user->modules()->updateExistingPivot($module->id, ['can_view' => false]);
        $this->get(route('documents.attachments.download', $attachmentId))->assertForbidden();

        $this->post(route('documents.attachments.store'), [
            'entity_type' => 'sale_invoice',
            'record_id' => $otherInvoice->id,
            'file' => UploadedFile::fake()->create('hors-entreprise.pdf', 12, 'application/pdf'),
        ])->assertNotFound();
    }

    private function createCompany(string $slug): Company
    {
        return Company::create([
            'name' => $slug,
            'slug' => $slug,
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
    }
}
