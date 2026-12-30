<?php

namespace App\Modules\Sales\Services;

use App\Models\Company;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class FneCertificationService
{
    public function certify(Company $company, SalesInvoice $invoice): array
    {
        abort_unless((int) $invoice->company_id === (int) $company->id, 404);

        $url = (string) config('services.fne.url');
        $key = (string) config('services.fne.key');

        if ($url !== '' && $key !== '') {
            try {
                $response = Http::acceptJson()
                    ->withToken($key)
                    ->timeout((int) config('services.fne.timeout', 15))
                    ->post(rtrim($url, '/') . '/invoices/sign', [
                        'reference' => $invoice->reference,
                        'invoice_date' => $invoice->invoice_date?->toDateString(),
                        'total_ht' => (float) $invoice->total_ht,
                        'total_tax' => (float) $invoice->total_tax,
                        'total_ttc' => (float) $invoice->total_ttc,
                        'currency' => $company->currency ?: 'XOF',
                    ]);

                if ($response->successful()) {
                    $fneNumber = (string) ($response->json('reference') ?? $response->json('fne_number') ?? '');
                    $qrPayload = (string) ($response->json('token') ?? $response->json('qr_payload') ?? '');

                    return $this->storeCertification($company, $invoice, 'certified', $fneNumber, $qrPayload, [
                        'mode' => 'live',
                        'http_status' => $response->status(),
                    ]);
                }

                return $this->storeCertification($company, $invoice, 'failed', null, null, [
                    'mode' => 'live',
                    'http_status' => $response->status(),
                ]);
            } catch (\Throwable $e) {
                return $this->storeCertification($company, $invoice, 'failed', null, null, [
                    'mode' => 'live',
                    'error' => $e::class,
                ]);
            }
        }

        // Mode préparation / bac à sable lorsque l'API DGI FNE n'est pas configurée
        $sandboxNumber = 'FNE-SANDBOX-' . strtoupper(Str::random(8));
        $qrPayload = json_encode([
            'mode' => 'sandbox',
            'company' => $company->name,
            'invoice' => $invoice->reference,
            'ttc' => (float) $invoice->total_ttc,
            'currency' => $company->currency ?: 'XOF',
            'number' => $sandboxNumber,
        ], JSON_UNESCAPED_UNICODE);

        return $this->storeCertification($company, $invoice, 'sandbox', $sandboxNumber, (string) $qrPayload, [
            'mode' => 'sandbox',
            'note' => 'Configurez FNE_API_URL et FNE_API_KEY pour la certification réelle DGI.',
        ]);
    }

    private function storeCertification(
        Company $company,
        SalesInvoice $invoice,
        string $status,
        ?string $fneNumber,
        ?string $qrPayload,
        array $summary,
    ): array {
        $certifiedAt = in_array($status, ['certified', 'sandbox'], true) ? now() : null;

        DB::table('fne_certifications')->updateOrInsert(
            ['sales_invoice_id' => $invoice->id],
            [
                'company_id' => $company->id,
                'status' => $status,
                'fne_number' => $fneNumber,
                'qr_payload' => $qrPayload,
                'certified_at' => $certifiedAt,
                'response_summary' => json_encode($summary, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        return [
            'status' => $status,
            'fne_number' => $fneNumber,
            'qr_payload' => $qrPayload,
            'certified_at' => $certifiedAt?->toIso8601String(),
        ];
    }
}
