<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AiAssistantService
{
    /**
     * Indique le fournisseur IA actif et les moteurs OCR disponibles.
     *
     * @return array{provider:string,model:string,remote_configured:bool}
     */
    public function status(): array
    {
        $resolved = $this->resolveProvider();

        return [
            'provider' => $resolved['provider'],
            'model' => $resolved['model'],
            'remote_configured' => $resolved['provider'] !== 'local-grounded',
        ];
    }

    /**
     * Génère une réponse contextualisée avec les données réelles de l'entreprise active.
     *
     * @param  array<int, array{role:string,content:string}>  $history
     * @return array{reply:string,provider:string,model:string}
     */
    public function reply(Company $company, string $userMessage, array $history = []): array
    {
        $context = $this->buildCompanyContext($company);
        $systemPrompt = $this->buildSystemPrompt($company, $context);
        $resolved = $this->resolveProvider();

        $answer = null;
        if ($resolved['provider'] === 'gemini') {
            $answer = $this->callGemini($systemPrompt, $history, $userMessage, $resolved['model']);
        } elseif ($resolved['provider'] === 'groq') {
            $answer = $this->callOpenAiCompatible(
                'https://api.groq.com/openai/v1/chat/completions',
                (string) config('services.ai.groq_key'),
                $resolved['model'],
                $systemPrompt,
                $history,
                $userMessage,
            );
        } elseif ($resolved['provider'] === 'openai') {
            $answer = $this->callOpenAiCompatible(
                rtrim((string) config('services.ai.api_url'), '/') . '/chat/completions',
                (string) config('services.ai.api_key'),
                $resolved['model'],
                $systemPrompt,
                $history,
                $userMessage,
            );
        }

        if ($answer !== null && trim($answer) !== '') {
            return [
                'reply' => trim($answer),
                'provider' => $resolved['provider'],
                'model' => $resolved['model'],
            ];
        }

        // Repli local déterministe connecté aux vraies données financières de la société
        return [
            'reply' => $this->localGroundedReply($company, $context, $userMessage),
            'provider' => 'local-grounded',
            'model' => 'fiducia-analyst-v1',
        ];
    }

    /**
     * Collecte uniquement les agrégats de l'entreprise active (isolation stricte).
     *
     * @return array<string, mixed>
     */
    public function buildCompanyContext(Company $company): array
    {
        $cid = $company->id;
        $today = now()->toDateString();

        $cash = 0.0;
        $revenue = 0.0;
        $expenses = 0.0;
        $receivables = 0.0;
        $payables = 0.0;
        $overdueTaxes = 0;
        $unpostedPayrolls = 0;
        $employeesCount = 0;
        $anomaliesCount = 0;
        $budgetAlerts = 0;

        try {
            if (Schema::hasTable('journal_items') && Schema::hasTable('journal_entries')) {
                $cash = (float) DB::table('journal_items')
                    ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
                    ->join('accounts', 'journal_items.account_id', '=', 'accounts.id')
                    ->where('journal_entries.company_id', $cid)
                    ->where('journal_entries.status', 'posted')
                    ->where('accounts.class_number', 5)
                    ->sum(DB::raw('journal_items.debit - journal_items.credit'));

                $revenue = (float) DB::table('journal_items')
                    ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
                    ->join('accounts', 'journal_items.account_id', '=', 'accounts.id')
                    ->where('journal_entries.company_id', $cid)
                    ->where('journal_entries.status', 'posted')
                    ->where('accounts.class_number', 7)
                    ->sum(DB::raw('journal_items.credit - journal_items.debit'));

                $expenses = (float) DB::table('journal_items')
                    ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
                    ->join('accounts', 'journal_items.account_id', '=', 'accounts.id')
                    ->where('journal_entries.company_id', $cid)
                    ->where('journal_entries.status', 'posted')
                    ->where('accounts.class_number', 6)
                    ->sum(DB::raw('journal_items.debit - journal_items.credit'));
            }

            if (Schema::hasTable('sales_invoices')) {
                $receivables = (float) DB::table('sales_invoices')
                    ->where('company_id', $cid)
                    ->whereNotIn('status', ['paid', 'cancelled'])
                    ->sum(DB::raw('total_ttc - amount_paid'));
            }

            if (Schema::hasTable('purchase_invoices')) {
                $payables = (float) DB::table('purchase_invoices')
                    ->where('company_id', $cid)
                    ->whereNotIn('status', ['paid', 'cancelled'])
                    ->sum(DB::raw('total_ttc - amount_paid'));
            }

            if (Schema::hasTable('fiscal_deadlines')) {
                $overdueTaxes = DB::table('fiscal_deadlines')
                    ->where('company_id', $cid)
                    ->where('status', 'pending')
                    ->where('deadline_date', '<', $today)
                    ->count();
            }

            if (Schema::hasTable('pay_runs')) {
                $unpostedPayrolls = DB::table('pay_runs')
                    ->where('company_id', $cid)
                    ->whereIn('status', ['calculated', 'validated'])
                    ->whereNull('accounting_entry_id')
                    ->count();
            }

            if (Schema::hasTable('employees')) {
                $employeesCount = DB::table('employees')
                    ->where('company_id', $cid)
                    ->where('status', 'active')
                    ->count();
            }

            if (Schema::hasTable('invoice_ocr_scans')) {
                $anomaliesCount = DB::table('invoice_ocr_scans')
                    ->where('company_id', $cid)
                    ->where('duplicate_warning', true)
                    ->count();
            }

            if (Schema::hasTable('budgets')) {
                $budgetAlerts = DB::table('budgets')
                    ->where('company_id', $cid)
                    ->where('fiscal_year', now()->year)
                    ->count();
            }
        } catch (\Throwable $e) {
            Log::warning('AI context aggregation failed', ['company_id' => $cid, 'exception' => $e->getMessage()]);
        }

        return [
            'currency' => $company->currency ?: 'XOF',
            'tax_regime' => $company->tax_regime ?: 'Non défini',
            'cash' => round($cash, 2),
            'revenue' => round($revenue, 2),
            'expenses' => round($expenses, 2),
            'net_result' => round($revenue - $expenses, 2),
            'receivables' => round($receivables, 2),
            'payables' => round($payables, 2),
            'overdue_taxes' => $overdueTaxes,
            'unposted_payrolls' => $unpostedPayrolls,
            'employees_active' => $employeesCount,
            'ocr_anomalies' => $anomaliesCount,
            'budgets_count' => $budgetAlerts,
            'as_of' => $today,
        ];
    }

    /**
     * @return array{provider:string,model:string}
     */
    private function resolveProvider(): array
    {
        $forced = strtolower(trim((string) config('services.ai.provider', '')));
        $geminiKey = (string) config('services.ai.gemini_key', '');
        $groqKey = (string) config('services.ai.groq_key', '');
        $customUrl = (string) config('services.ai.api_url', '');

        if ($forced === 'gemini' && $geminiKey !== '') {
            return ['provider' => 'gemini', 'model' => (string) config('services.ai.gemini_model', 'gemini-2.5-flash')];
        }
        if ($forced === 'groq' && $groqKey !== '') {
            return ['provider' => 'groq', 'model' => (string) config('services.ai.groq_model', 'llama-3.3-70b-versatile')];
        }
        if ($forced === 'openai' && $customUrl !== '') {
            return ['provider' => 'openai', 'model' => (string) config('services.ai.model', 'llama-3.3-70b-versatile')];
        }

        if ($forced === '' || $forced === 'auto') {
            if ($geminiKey !== '') {
                return ['provider' => 'gemini', 'model' => (string) config('services.ai.gemini_model', 'gemini-2.5-flash')];
            }
            if ($groqKey !== '') {
                return ['provider' => 'groq', 'model' => (string) config('services.ai.groq_model', 'llama-3.3-70b-versatile')];
            }
            if ($customUrl !== '') {
                return ['provider' => 'openai', 'model' => (string) config('services.ai.model', 'llama-3.3-70b-versatile')];
            }
        }

        return ['provider' => 'local-grounded', 'model' => 'fiducia-analyst-v1'];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function buildSystemPrompt(Company $company, array $context): string
    {
        $json = json_encode($context, JSON_UNESCAPED_UNICODE);

        return "Tu es l'assistant IA financier, comptable SYSCOHADA et paie/fiscalité Côte d'Ivoire (UEMOA) intégré à Fiducia Africa Finance.\n"
            . "Réponds toujours en français clair, précis et professionnel.\n"
            . "Entreprise active : {$company->name}.\n"
            . "Données temps réel vérifiées (JSON) : {$json}.\n"
            . "Règles :\n"
            . "- Base tes chiffres EXCLUSIVEMENT sur les données temps réel ci-dessus ; ne les invente jamais.\n"
            . "- Si l'utilisateur demande une action de saisie (lettrage, clôture, paie, OCR, FEC, FNE), indique-lui le menu exact dans Fiducia.\n"
            . "- Donne des recommandations concrètes adaptées au référentiel SYSCOHADA et au Code du Travail / CGI ivoirien.";
    }

    /**
     * @param  array<int, array{role:string,content:string}>  $history
     */
    private function callGemini(string $systemPrompt, array $history, string $userMessage, string $model): ?string
    {
        $key = (string) config('services.ai.gemini_key');
        if ($key === '') {
            return null;
        }

        $contents = [];
        foreach (array_slice($history, -10) as $msg) {
            $contents[] = [
                'role' => $msg['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $msg['content']]],
            ];
        }
        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $userMessage]],
        ];

        try {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";
            $response = Http::acceptJson()
                ->asJson()
                ->withHeaders(['x-goog-api-key' => $key])
                ->timeout((int) config('services.ai.timeout', 25))
                ->post($url, [
                    'system_instruction' => [
                        'parts' => [['text' => $systemPrompt]],
                    ],
                    'contents' => $contents,
                    'generationConfig' => [
                        'temperature' => 0.3,
                        'maxOutputTokens' => 1024,
                    ],
                ]);

            if (! $response->successful()) {
                Log::warning('Gemini API returned non-success', ['status' => $response->status()]);

                return null;
            }

            return $response->json('candidates.0.content.parts.0.text');
        } catch (\Throwable $e) {
            Log::warning('Gemini API call failed', ['exception' => $e::class]);

            return null;
        }
    }

    /**
     * @param  array<int, array{role:string,content:string}>  $history
     */
    private function callOpenAiCompatible(
        string $endpoint,
        string $apiKey,
        string $model,
        string $systemPrompt,
        array $history,
        string $userMessage,
    ): ?string {
        $messages = [['role' => 'system', 'content' => $systemPrompt]];
        foreach (array_slice($history, -10) as $msg) {
            $messages[] = [
                'role' => $msg['role'] === 'assistant' ? 'assistant' : 'user',
                'content' => $msg['content'],
            ];
        }
        $messages[] = ['role' => 'user', 'content' => $userMessage];

        try {
            $req = Http::acceptJson()->asJson()->timeout((int) config('services.ai.timeout', 25));
            if ($apiKey !== '') {
                $req = $req->withToken($apiKey);
            }

            $response = $req->post($endpoint, [
                'model' => $model,
                'messages' => $messages,
                'temperature' => 0.3,
                'max_tokens' => 1024,
            ]);

            if (! $response->successful()) {
                Log::warning('AI OpenAI-compatible API returned non-success', ['status' => $response->status()]);

                return null;
            }

            return $response->json('choices.0.message.content');
        } catch (\Throwable $e) {
            Log::warning('AI OpenAI-compatible call failed', ['exception' => $e::class]);

            return null;
        }
    }

    /**
     * Moteur local intelligent connecté aux données réelles de la société active
     * (utilisé automatiquement si aucune clé gratuite Gemini/Groq n'est renseignée).
     *
     * @param  array<string, mixed>  $ctx
     */
    private function localGroundedReply(Company $company, array $ctx, string $question): string
    {
        $q = mb_strtolower($question);
        $fmt = static fn (float $v): string => number_format($v, 0, ',', ' ') . ' ' . $ctx['currency'];

        $summary = "Synthèse en direct pour **{$company->name}** (au {$ctx['as_of']}) :\n"
            . "- Trésorerie (Cl. 5) : **{$fmt((float) $ctx['cash'])}**\n"
            . "- Chiffre d’affaires (Cl. 7) : **{$fmt((float) $ctx['revenue'])}**\n"
            . "- Charges (Cl. 6) : **{$fmt((float) $ctx['expenses'])}**\n"
            . "- Résultat net estimé : **{$fmt((float) $ctx['net_result'])}**\n"
            . "- Créances clients à encaisser : **{$fmt((float) $ctx['receivables'])}**\n"
            . "- Dettes fournisseurs à régler : **{$fmt((float) $ctx['payables'])}**";

        if (str_contains($q, 'trésor') || str_contains($q, 'tresor') || str_contains($q, 'cash') || str_contains($q, 'banque')) {
            $projected = (float) $ctx['cash'] + (float) $ctx['receivables'] - (float) $ctx['payables'];

            return "Votre solde de trésorerie validé (Classe 5) est de **{$fmt((float) $ctx['cash'])}**.\n"
                . "En intégrant les créances clients ({$fmt((float) $ctx['receivables'])}) et les dettes fournisseurs ({$fmt((float) $ctx['payables'])}), la position nette projetée est de **{$fmt($projected)}**.\n\n"
                . "Accès direct : **Suite Opérations & FNE → Prévisionnel 30/60/90j** (`/operations/suite`).";
        }

        if (str_contains($q, 'paie') || str_contains($q, 'salair') || str_contains($q, 'cnps') || str_contains($q, 'fdfp') || str_contains($q, '301')) {
            return "Effectif actif : **{$ctx['employees_active']} salarié(s)**.\n"
                . "Périodes de paie calculées/validées en attente de comptabilisation OD : **{$ctx['unposted_payrolls']}**.\n\n"
                . "Raccourcis utiles :\n"
                . "- **Paie** (`/paie`) pour valider/comptabiliser l'OD.\n"
                . "- **Suite Paie & RH (CI)** (`/paie/suite-ci`) pour le pointage HS, prêts compte 421, STC et exports **DISA/CNPS, FDFP, État 301**.";
        }

        if (str_contains($q, 'fisc') || str_contains($q, 'impôt') || str_contains($q, 'impot') || str_contains($q, 'tva') || str_contains($q, 'its') || str_contains($q, 'retard')) {
            return "Régime fiscal : **{$ctx['tax_regime']}**.\n"
                . "Échéances fiscales en retard : **{$ctx['overdue_taxes']}**.\n\n"
                . "Consultez **Fiscalité** (`/fiscalite`) ou le **Cockpit multi-dossiers** (`/cabinet/cockpit`) pour prioriser les déclarations urgentes.";
        }

        if (str_contains($q, 'lettr') || str_contains($q, 'clôtur') || str_contains($q, 'clotur') || str_contains($q, 'fec') || str_contains($q, 'liasse') || str_contains($q, 'syscohada') || str_contains($q, 'bilan')) {
            return "Résultat net actuel : **{$fmt((float) $ctx['net_result'])}** (Produits {$fmt((float) $ctx['revenue'])} − Charges {$fmt((float) $ctx['expenses'])}).\n\n"
                . "Rendez-vous dans **Conformité SYSCOHADA** (`/comptabilite/conformite`) pour :\n"
                . "- le **lettrage / délettrage 411 & 401** et la **balance âgée**,\n"
                . "- la **clôture d'exercice & génération auto des À-nouveaux (AN)**,\n"
                . "- l'export de la **Liasse SYSCOHADA (PDF/Excel)** et du **FEC** (18 colonnes).";
        }

        if (str_contains($q, 'ocr') || str_contains($q, 'doublon') || str_contains($q, 'anomal') || str_contains($q, 'facture')) {
            return "Alertes doublons/anomalies OCR enregistrées : **{$ctx['ocr_anomalies']}**.\n"
                . "Utilisez **Échanges, OCR & Import → Assistant OCR & Anomalies** (`/pilotage?tab=ocr`) pour extraire automatiquement le texte d'un PDF ou d'une image de facture et détecter doublons ou écarts HT + TVA ≠ TTC.";
        }

        return $summary
            . "\n\n**Alertes opérationnelles** :\n"
            . "- Échéances fiscales en retard : **{$ctx['overdue_taxes']}**\n"
            . "- Paies à comptabiliser : **{$ctx['unposted_payrolls']}**\n"
            . "- Anomalies/doublons OCR : **{$ctx['ocr_anomalies']}**\n\n"
            . "*(Mode analyse locale active — ajoutez gratuitement une clé `GEMINI_API_KEY` ou `GROQ_API_KEY` sur Render pour activer la génération LLM libre.)*";
    }
}
