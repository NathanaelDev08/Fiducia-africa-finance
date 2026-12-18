<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Support\PdfBranding;
use Tests\TestCase;

class DocumentPdfBrandingTest extends TestCase
{
    public function test_invoice_pdf_uses_shared_company_branding_and_xof_currency_label(): void
    {
        $html = view('documents.invoice-pdf', [
            'company' => $company = $this->company(),
            'brandLogo' => PdfBranding::logo($company),
            'doc' => [
                'kind' => 'sale',
                'title' => 'FACTURE',
                'number' => 'FAC-001',
                'date' => '2026-12-01',
                'due_date' => '2026-12-31',
                'status' => 'paid',
                'party' => ['name' => 'Client', 'code' => 'CLI-001', 'address' => 'Abidjan', 'phone' => '+225', 'email' => 'client@example.test', 'tax_number' => 'CI-TAX', 'account_number' => '411001'],
                'items' => [['label' => 'Service', 'qty' => 1, 'pu' => 1000, 'tax' => 18, 'total' => 1000, 'code' => 'SER-001', 'warehouse' => 'Principal', 'lot' => 'LOT-001']],
                'total_ht' => 1000,
                'total_tax' => 180,
                'total_ttc' => 1180,
                'amount_paid' => 1180,
                'approval_status' => 'posted',
                'accounting_entry' => ['reference' => 'VTES-FAC-001', 'status' => 'posted', 'entry_date' => '2026-12-01'],
                'payments' => [['reference' => 'ENC-001', 'date' => '2026-12-10', 'method' => 'bank', 'amount' => 1180, 'posted' => true]],
                'attachments' => [['name' => 'bon-livraison.pdf', 'type' => 'delivery_note', 'date' => '2026-12-01']],
                'credit_notes' => [],
                'notes' => 'Paiement à 30 jours',
                'trace_url' => 'https://example.test/integration/sales_invoice/1',
            ],
        ])->render();

        $this->assertStringContainsString('FIDUCIA DEMO', $html);
        $this->assertStringContainsString('N° fiscal : TAX-123', $html);
        $this->assertStringContainsString('pdf-brand-logo', $html);
        $this->assertStringContainsString('FAC-001', $html);
        $this->assertStringContainsString('1 180 FCFA', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringContainsString('CLI-001', $html);
        $this->assertStringContainsString('SER-001', $html);
        $this->assertStringContainsString('Principal', $html);
        $this->assertStringContainsString('LOT-001', $html);
        $this->assertStringContainsString('VTES-FAC-001', $html);
        $this->assertStringContainsString('ENC-001', $html);
        $this->assertStringContainsString('bon-livraison.pdf', $html);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4')->output();
        $this->assertStringStartsWith('%PDF-', $pdf);
    }

    public function test_receipt_pdf_uses_shared_company_branding_without_unsupported_company_fields(): void
    {
        $html = view('documents.receipt-pdf', [
            'company' => $company = $this->company(),
            'brandLogo' => PdfBranding::logo($company),
            'doc' => [
                'source' => 'client',
                'number' => 'REC-001',
                'date' => '2026-12-01',
                'amount' => 2500,
                'method' => 'Virement bancaire',
                'party_name' => 'Client',
                'party_code' => 'CLI-001',
                'party_tax_number' => 'CI-TAX',
                'party_address' => 'Abidjan',
                'party_phone' => '+225',
                'party_email' => 'client@example.test',
                'invoice_ref' => 'FAC-001',
                'restant' => 0,
                'invoice_status' => 'paid',
                'accounting_entry' => ['reference' => 'ENC-FAC-001', 'status' => 'posted', 'entry_date' => '2026-12-01'],
                'payment_posted' => true,
            ],
        ])->render();

        $this->assertStringContainsString('FIDUCIA DEMO', $html);
        $this->assertStringContainsString('N° fiscal : TAX-123', $html);
        $this->assertStringContainsString('REÇU DE PAIEMENT', $html);
        $this->assertStringContainsString('2 500,00 FCFA', $html);
        $this->assertStringContainsString('CLI-001', $html);
        $this->assertStringContainsString('ENC-FAC-001', $html);
    }

    public function test_invoice_pdf_preserves_fractional_amounts_on_existing_xof_documents(): void
    {
        $html = view('documents.invoice-pdf', [
            'company' => $company = $this->company(),
            'brandLogo' => PdfBranding::logo($company),
            'doc' => [
                'kind' => 'sale',
                'title' => 'FACTURE',
                'number' => 'FAC-DECIMAL',
                'date' => '2026-12-01',
                'due_date' => null,
                'status' => 'draft',
                'party' => ['name' => 'Client'],
                'items' => [['label' => 'Service', 'qty' => 1, 'pu' => 1.25, 'tax' => 18, 'total' => 1.25]],
                'total_ht' => 1.25,
                'total_tax' => 0.23,
                'total_ttc' => 1.48,
                'amount_paid' => 0,
                'approval_status' => null,
                'accounting_entry' => null,
                'payments' => [],
                'attachments' => [],
                'credit_notes' => [],
                'notes' => null,
                'trace_url' => null,
            ],
        ])->render();

        $this->assertStringContainsString('1,25 FCFA', $html);
        $this->assertStringContainsString('1,48 FCFA', $html);
    }

    private function company(): Company
    {
        return (new Company())->forceFill([
            'name' => 'Fiducia Demo',
            'address' => 'Abidjan',
            'phone' => '+225 00 00 00 00',
            'email' => 'contact@example.test',
            'rccm' => 'CI-ABJ-001',
            'ncc' => 'NCC-123',
            'tax_id' => 'TAX-123',
            'social_id' => 'CNPS-123',
            'currency' => 'XOF',
        ]);
    }
}
