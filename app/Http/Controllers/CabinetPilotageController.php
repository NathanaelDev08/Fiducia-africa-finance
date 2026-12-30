<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Journal;
use App\Services\FreeOcrService;
use App\Services\SmartImportAndAnomalyService;
use App\Services\TenantCompanyAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class CabinetPilotageController extends Controller
{
    public function __construct(
        private readonly SmartImportAndAnomalyService $smart,
        private readonly TenantCompanyAccessService $access,
        private readonly FreeOcrService $ocr,
    ) {}

    /**
     * Cockpit multi-dossiers pour cabinets (/cabinet/cockpit).
     */
    public function cockpit(Request $request)
    {
        $user = $request->user();
        $companies = $this->access->accessibleCompanies($user);

        $rows = $companies->map(function (Company $company) {
            $overdueTaxes = DB::table('fiscal_deadlines')
                ->where('company_id', $company->id)
                ->where('status', 'pending')
                ->where('deadline_date', '<', now()->toDateString())
                ->count();

            $unpostedPayrolls = DB::table('pay_runs')
                ->where('company_id', $company->id)
                ->whereIn('status', ['calculated', 'validated'])
                ->whereNull('accounting_entry_id')
                ->count();

            $unmatchedBankLines = DB::table('bank_statement_lines')
                ->join('bank_statements', 'bank_statement_lines.bank_statement_id', '=', 'bank_statements.id')
                ->where('bank_statements.company_id', $company->id)
                ->where('bank_statement_lines.status', '!=', 'matched')
                ->count();

            $anomalies = DB::table('invoice_ocr_scans')
                ->where('company_id', $company->id)
                ->where('duplicate_warning', true)
                ->count();

            $pendingDocs = DB::table('cabinet_messages')
                ->where('company_id', $company->id)
                ->where('is_document_request', true)
                ->whereNull('resolved_at')
                ->count();

            $riskScore = ($overdueTaxes * 3) + ($unpostedPayrolls * 2) + min(5, $unmatchedBankLines) + ($anomalies * 2);

            return [
                'id' => $company->id,
                'name' => $company->name,
                'currency' => $company->currency ?: 'XOF',
                'overdue_taxes' => $overdueTaxes,
                'unposted_payrolls' => $unpostedPayrolls,
                'unmatched_bank_lines' => $unmatchedBankLines,
                'anomalies' => $anomalies,
                'pending_documents' => $pendingDocs,
                'risk_level' => $riskScore >= 6 ? 'high' : ($riskScore >= 2 ? 'medium' : 'low'),
            ];
        })->values();

        return Inertia::render('Cabinet/Cockpit', [
            'dossiers' => $rows,
            'totals' => [
                'companies' => $rows->count(),
                'overdue_taxes' => $rows->sum('overdue_taxes'),
                'unposted_payrolls' => $rows->sum('unposted_payrolls'),
                'unmatched_bank_lines' => $rows->sum('unmatched_bank_lines'),
                'anomalies' => $rows->sum('anomalies'),
            ],
        ]);
    }

    /**
     * Hub Échanges Cabinet↔Client, Import bancaire intelligent & Assistant OCR/Anomalies.
     */
    public function pilotageHub(Request $request)
    {
        $company = $this->currentCompany($request);

        $messages = DB::table('cabinet_messages')
            ->join('users', 'cabinet_messages.user_id', '=', 'users.id')
            ->where('cabinet_messages.company_id', $company->id)
            ->orderByDesc('cabinet_messages.created_at')
            ->limit(100)
            ->get(['cabinet_messages.*', 'users.name as author_name']);

        $rules = DB::table('bank_categorization_rules')
            ->join('accounts', 'bank_categorization_rules.target_account_id', '=', 'accounts.id')
            ->where('bank_categorization_rules.company_id', $company->id)
            ->orderBy('bank_categorization_rules.priority')
            ->get([
                'bank_categorization_rules.*',
                'accounts.number as account_number',
                'accounts.name as account_name',
            ]);

        $scans = DB::table('invoice_ocr_scans')
            ->where('company_id', $company->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(function ($scan) {
                $scan->anomaly_flags = json_decode((string) $scan->anomaly_flags, true) ?: [];
                return $scan;
            });

        return Inertia::render('System/PilotageHub', [
            'initialTab' => $request->query('tab', 'messages'),
            'messages' => $messages,
            'rules' => $rules,
            'accounts' => Account::where('company_id', $company->id)->orderBy('number')->get(['id', 'number', 'name']),
            'journals' => Journal::where('company_id', $company->id)->orderBy('code')->get(['id', 'code', 'name']),
            'scans' => $scans,
            'ocrEngines' => $this->ocr->availableEngines(),
            'parsedBankPreview' => session('parsed_bank_preview', []),
        ]);
    }

    public function storeMessage(Request $request)
    {
        $company = $this->currentCompany($request);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'entity_type' => ['nullable', 'in:general,invoice,entry,declaration'],
            'entity_id' => ['nullable', 'integer', 'min:1'],
            'is_document_request' => ['nullable', 'boolean'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,png,jpg,jpeg,xlsx,csv', 'max:10240'],
        ]);

        $attachmentName = null;
        $attachmentPath = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $attachmentName = $file->getClientOriginalName();
            $attachmentPath = $file->store("cabinet-messages/{$company->id}");
        }

        DB::table('cabinet_messages')->insert([
            'company_id' => $company->id,
            'cabinet_id' => $company->cabinet_id,
            'user_id' => $request->user()->id,
            'entity_type' => $data['entity_type'] ?? 'general',
            'entity_id' => $data['entity_id'] ?? null,
            'body' => $data['body'],
            'attachment_name' => $attachmentName,
            'attachment_path' => $attachmentPath,
            'is_document_request' => (bool) ($data['is_document_request'] ?? false),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Message enregistré dans l’espace d’échange.');
    }

    public function resolveMessage(Request $request, int $messageId)
    {
        $company = $this->currentCompany($request);
        DB::table('cabinet_messages')
            ->where('company_id', $company->id)
            ->where('id', $messageId)
            ->update(['resolved_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'Demande marquée comme complétée.');
    }

    public function storeRule(Request $request)
    {
        $company = $this->currentCompany($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'keyword' => ['required', 'string', 'max:120'],
            'target_account_id' => ['required', 'integer', 'min:1'],
            'journal_id' => ['nullable', 'integer', 'min:1'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);
        abort_unless(Account::where('company_id', $company->id)->whereKey($data['target_account_id'])->exists(), 404);

        DB::table('bank_categorization_rules')->insert([
            'company_id' => $company->id,
            'name' => $data['name'],
            'keyword' => $data['keyword'],
            'target_account_id' => $data['target_account_id'],
            'journal_id' => $data['journal_id'] ?? null,
            'priority' => $data['priority'] ?? 100,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Règle de catégorisation bancaire ajoutée.');
    }

    public function previewSmartBankImport(Request $request)
    {
        $company = $this->currentCompany($request);
        $request->validate(['file' => ['required', 'file', 'max:5120']]);

        $file = $request->file('file');
        $content = (string) file_get_contents($file->getRealPath());
        $rows = $this->smart->parseBankFile($content, (string) $file->getClientOriginalExtension());

        $preview = array_map(function (array $row) use ($company) {
            $match = $this->smart->matchRule($company, $row['description']);
            return array_merge($row, [
                'suggested_account' => $match ? "{$match['account_number']} — {$match['account_name']}" : null,
                'rule_name' => $match['rule_name'] ?? null,
            ]);
        }, array_slice($rows, 0, 100));

        return back()
            ->with('parsed_bank_preview', $preview)
            ->with('success', count($preview) . ' ligne(s) bancaire(s) analysée(s) et catégorisée(s).');
    }

    public function analyzeInvoice(Request $request)
    {
        $company = $this->currentCompany($request);
        $data = $request->validate([
            'file' => ['nullable', 'file', 'mimes:pdf,txt,png,jpg,jpeg', 'max:10240'],
            'raw_text' => ['nullable', 'string', 'max:10000'],
        ]);

        $filename = $request->hasFile('file')
            ? $request->file('file')->getClientOriginalName()
            : 'saisie-manuelle.txt';
        $rawText = (string) ($data['raw_text'] ?? '');
        $ocrEngine = 'manual';

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $ocrResult = $this->ocr->extract(
                $file->getRealPath(),
                (string) $file->getClientOriginalExtension(),
            );
            $ocrEngine = $ocrResult['engine'];
            if ($ocrResult['text'] !== '') {
                $rawText = trim($rawText . "\n" . $ocrResult['text']);
            }
        }

        $result = $this->smart->analyzeInvoiceText($company, $filename, $rawText);
        if ($ocrEngine !== 'manual' && $ocrEngine !== 'heuristic-only' && $rawText !== '') {
            $result['confidence'] = min(100, $result['confidence'] + 10);
        }

        DB::table('invoice_ocr_scans')->insert([
            'company_id' => $company->id,
            'user_id' => $request->user()->id,
            'original_filename' => $filename,
            'extracted_supplier' => $result['extracted_supplier'],
            'extracted_reference' => $result['extracted_reference'],
            'extracted_date' => $result['extracted_date'],
            'extracted_ht' => $result['extracted_ht'],
            'extracted_tax' => $result['extracted_tax'],
            'extracted_ttc' => $result['extracted_ttc'],
            'confidence' => $result['confidence'],
            'duplicate_warning' => $result['duplicate_warning'],
            'anomaly_flags' => json_encode($result['anomaly_flags'], JSON_UNESCAPED_UNICODE),
            'status' => "ocr:{$ocrEngine}",
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', "Analyse terminée via {$ocrEngine} (confiance {$result['confidence']} %)" . ($result['duplicate_warning'] ? ' — alerte doublon !' : '.'));
    }
}
