<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Support\Facades\DB;

class SmartImportAndAnomalyService
{
    /**
     * Analyse OFX, XML CAMT.053 ou CSV bancaire en lignes normalisées.
     *
     * @return array<int, array{date:string,reference:string,description:string,debit:float,credit:float}>
     */
    public function parseBankFile(string $content, string $extension): array
    {
        $ext = strtolower($extension);
        $rows = [];

        if ($ext === 'ofx' || str_contains($content, '<STMTTRN>')) {
            preg_match_all('/<STMTTRN>(.*?)<\/STMTTRN>/si', $content, $blocks);
            foreach ($blocks[1] as $block) {
                $dateRaw = $this->ofxTag($block, 'DTPOSTED');
                $date = strlen($dateRaw) >= 8
                    ? substr($dateRaw, 0, 4) . '-' . substr($dateRaw, 4, 2) . '-' . substr($dateRaw, 6, 2)
                    : now()->toDateString();
                $amount = (float) str_replace(',', '.', $this->ofxTag($block, 'TRNAMT'));
                $rows[] = [
                    'date' => $date,
                    'reference' => $this->ofxTag($block, 'FITID') ?: 'OFX',
                    'description' => trim($this->ofxTag($block, 'NAME') . ' ' . $this->ofxTag($block, 'MEMO')),
                    'debit' => $amount < 0 ? abs($amount) : 0.0,
                    'credit' => $amount > 0 ? $amount : 0.0,
                ];
            }

            return $rows;
        }

        if ($ext === 'xml' || str_contains($content, 'BkToCstmrStmt')) {
            $xml = @simplexml_load_string($content);
            if ($xml !== false) {
                $xml->registerXPathNamespace('c', $xml->getDocNamespaces()[''] ?? 'urn:iso:std:iso:20022:tech:xsd:camt.053.001.02');
                foreach ($xml->xpath('//c:Ntry | //Ntry') ?: [] as $entry) {
                    $amount = (float) ($entry->Amt ?? 0);
                    $indicator = strtoupper((string) ($entry->CdtDbtInd ?? 'CRDT'));
                    $date = (string) ($entry->BookgDt->Dt ?? now()->toDateString());
                    $desc = (string) ($entry->AddtlNtryInf ?? ($entry->NtryDtls->TxDtls->RmtInf->Ustrd ?? 'Mouvement CAMT'));
                    $rows[] = [
                        'date' => substr($date, 0, 10),
                        'reference' => (string) ($entry->AcctSvcrRef ?? 'CAMT'),
                        'description' => trim($desc),
                        'debit' => $indicator === 'DBIT' ? abs($amount) : 0.0,
                        'credit' => $indicator === 'CRDT' ? abs($amount) : 0.0,
                    ];
                }

                return $rows;
            }
        }

        // Fallback CSV
        $lines = preg_split('/\r\n|\r|\n/', trim($content)) ?: [];
        foreach (array_slice($lines, 1) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $cols = str_getcsv($line, str_contains($line, ';') ? ';' : ',');
            if (count($cols) < 4) {
                continue;
            }
            $rows[] = [
                'date' => trim($cols[0]),
                'reference' => trim($cols[1] ?? 'CSV'),
                'description' => trim($cols[2] ?? ''),
                'debit' => (float) str_replace([' ', ','], ['', '.'], $cols[3] ?? '0'),
                'credit' => (float) str_replace([' ', ','], ['', '.'], $cols[4] ?? '0'),
            ];
        }

        return $rows;
    }

    /**
     * Applique les règles automatiques de catégorisation bancaire.
     */
    public function matchRule(Company $company, string $description): ?array
    {
        $rules = DB::table('bank_categorization_rules')
            ->join('accounts', 'bank_categorization_rules.target_account_id', '=', 'accounts.id')
            ->where('bank_categorization_rules.company_id', $company->id)
            ->where('bank_categorization_rules.is_active', true)
            ->orderBy('bank_categorization_rules.priority')
            ->get([
                'bank_categorization_rules.id',
                'bank_categorization_rules.name',
                'bank_categorization_rules.keyword',
                'accounts.number as account_number',
                'accounts.name as account_name',
            ]);

        $haystack = mb_strtolower($description);
        foreach ($rules as $rule) {
            if (str_contains($haystack, mb_strtolower($rule->keyword))) {
                return [
                    'rule_id' => $rule->id,
                    'rule_name' => $rule->name,
                    'account_number' => $rule->account_number,
                    'account_name' => $rule->account_name,
                ];
            }
        }

        return null;
    }

    /**
     * Extraction locale heuristique (OCR/texte) + détection de doublons et anomalies.
     */
    public function analyzeInvoiceText(Company $company, string $filename, string $rawText): array
    {
        $text = $filename . "\n" . $rawText;
        $anomalies = [];

        $reference = null;
        if (preg_match('/\b(FAC|FA|INV|FV)[-_ ]?(\d{2,}[-\w]*)/i', $text, $m)) {
            $reference = strtoupper($m[1] . '-' . $m[2]);
        }

        $date = null;
        if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $text, $m)) {
            $date = $m[1];
        } elseif (preg_match('/\b(\d{2})\/(\d{2})\/(\d{4})\b/', $text, $m)) {
            $date = "{$m[3]}-{$m[2]}-{$m[1]}";
        }

        $ht = $this->extractAmount($text, '/\bHT\s*[:=]?\s*([\d\s.,]+)/i');
        $tax = $this->extractAmount($text, '/\bTVA\s*[:=]?\s*([\d\s.,]+)/i');
        $ttc = $this->extractAmount($text, '/\bTTC\s*[:=]?\s*([\d\s.,]+)/i');

        $supplier = null;
        if (preg_match('/Fournisseur\s*[:=]\s*([^\r\n]+)/i', $rawText, $m)) {
            $supplier = trim($m[1]);
        }

        if ($ht !== null && $tax !== null && $ttc !== null && abs(($ht + $tax) - $ttc) > 1.0) {
            $anomalies[] = "Écart arithmétique détecté : HT ({$ht}) + TVA ({$tax}) ≠ TTC ({$ttc}).";
        }

        $duplicate = false;
        if ($reference) {
            $duplicate = DB::table('purchase_invoices')
                ->where('company_id', $company->id)
                ->where('reference', $reference)
                ->exists();
        }
        if (! $duplicate && $ttc !== null) {
            $duplicate = DB::table('purchase_invoices')
                ->where('company_id', $company->id)
                ->where('total_ttc', $ttc)
                ->when($date, fn ($q) => $q->where('invoice_date', $date))
                ->exists();
        }
        if ($duplicate) {
            $anomalies[] = 'Doublon potentiel détecté dans les factures fournisseurs existantes.';
        }

        $score = 20;
        if ($reference) $score += 20;
        if ($date) $score += 15;
        if ($supplier) $score += 15;
        if ($ttc !== null) $score += 30;

        return [
            'extracted_supplier' => $supplier,
            'extracted_reference' => $reference,
            'extracted_date' => $date,
            'extracted_ht' => $ht,
            'extracted_tax' => $tax,
            'extracted_ttc' => $ttc,
            'confidence' => min(100, $score),
            'duplicate_warning' => $duplicate,
            'anomaly_flags' => $anomalies,
        ];
    }

    private function ofxTag(string $block, string $tag): string
    {
        if (preg_match('/<' . $tag . '>([^<\r\n]+)/i', $block, $m)) {
            return trim($m[1]);
        }

        return '';
    }

    private function extractAmount(string $text, string $pattern): ?float
    {
        if (! preg_match($pattern, $text, $m)) {
            return null;
        }
        $clean = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], $m[1]);
        return is_numeric($clean) ? round((float) $clean, 2) : null;
    }
}
