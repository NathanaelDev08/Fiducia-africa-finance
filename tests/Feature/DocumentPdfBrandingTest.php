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
                'party' => ['name' => 'Client', 'address' => '', 'phone' => '', 'email' => '', 'tax_number' => ''],
                'items' => [['label' => 'Service', 'qty' => 1, 'pu' => 1000, 'tax' => 18, 'total' => 1000]],
                'total_ht' => 1000,
                'total_tax' => 180,
                'total_ttc' => 1180,
                'amount_paid' => 1180,
            ],
        ])->render();

        $this->assertStringContainsString('FIDUCIA DEMO', $html);
        $this->assertStringContainsString('N° fiscal : TAX-123', $html);
        $this->assertStringContainsString('pdf-brand-logo', $html);
        $this->assertStringContainsString('FAC-001', $html);
        $this->assertStringContainsString('1 180 FCFA', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);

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
                'invoice_ref' => 'FAC-001',
                'restant' => 0,
            ],
        ])->render();

        $this->assertStringContainsString('FIDUCIA DEMO', $html);
        $this->assertStringContainsString('N° fiscal : TAX-123', $html);
        $this->assertStringContainsString('REÇU DE PAIEMENT', $html);
        $this->assertStringContainsString('2 500,00 FCFA', $html);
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
