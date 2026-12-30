<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayrollVariable;
use App\Modules\Tax\Services\FiscalCalendarService;
use App\Modules\Treasury\Services\TreasuryForecastService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AiAssistantService
{
    public const MODULES = [
        'accounting', 'sales', 'purchasing', 'payroll', 'hr',
        'tax', 'treasury', 'cash', 'inventory', 'assets', 'documents', 'reports', 'settings',
    ];

    public function __construct(
        private readonly TenantCompanyAccessService $tenantAccess,
        private readonly TreasuryForecastService $forecastService,
    ) {}

    /**
     * Indique le fournisseur IA actif.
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
     * Résout les droits exacts de l'utilisateur sur chaque module de l'entreprise active.
     *
     * @return array<string, array{view:bool,create:bool,edit:bool,delete:bool}>
     */
    public function userPermissions(Company $company, ?User $user): array
    {
        $perms = [];
        if (! $user) {
            foreach (self::MODULES as $m) {
                $perms[$m] = ['view' => false, 'create' => false, 'edit' => false, 'delete' => false];
            }

            return $perms;
        }

        $isAdmin = $user->isSuperAdmin();
        if (! $isAdmin) {
            $access = $this->tenantAccess->resolveAccess($user, $company);
            if ($access?->source === 'system_admin') {
                $isAdmin = true;
            } elseif ($access?->source === 'company_membership' && in_array($access->role, ['admin', 'admin-company'], true)) {
                $isAdmin = true;
            } elseif ($access?->source === 'cabinet_mandate' && ($access->allows('company.manage_company') || $access->allows('company.manage_members'))) {
                $isAdmin = true;
            }
        }

        foreach (self::MODULES as $module) {
            if ($isAdmin) {
                $perms[$module] = ['view' => true, 'create' => true, 'edit' => true, 'delete' => true];
            } else {
                $perms[$module] = [
                    'view' => $user->hasModulePermission($module, 'can_view'),
                    'create' => $user->hasModulePermission($module, 'can_create'),
                    'edit' => $user->hasModulePermission($module, 'can_edit'),
                    'delete' => $user->hasModulePermission($module, 'can_delete'),
                ];
            }
        }

        return $perms;
    }

    /**
     * Génère une réponse contextualisée avec les données réelles autorisées et des actions guidées.
     *
     * @param  array<int, array{role:string,content:string}>  $history
     * @return array{reply:string,provider:string,model:string,actions:array<int,array<string,mixed>>}
     */
    public function reply(Company $company, string $userMessage, array $history = [], ?User $user = null): array
    {
        $permissions = $this->userPermissions($company, $user);
        $context = $this->buildCompanyContext($company, $user, $permissions);
        $actions = $this->suggestActions($userMessage, $permissions, $context);
        $resolved = $this->resolveProvider();

        $answer = null;
        if ($resolved['provider'] !== 'local-grounded') {
            $systemPrompt = $this->buildSystemPrompt($company, $context, $permissions);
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
        }

        if ($answer !== null && trim($answer) !== '') {
            return [
                'reply' => trim($answer),
                'provider' => $resolved['provider'],
                'model' => $resolved['model'],
                'actions' => $actions,
            ];
        }

        return [
            'reply' => $this->localGroundedReply($company, $context, $permissions, $userMessage),
            'provider' => 'local-grounded',
            'model' => 'fiducia-analyst-v2',
            'actions' => $actions,
        ];
    }

    /**
     * Exécute une action sécurisée demandée depuis le chat, en vérifiant les droits de l'utilisateur.
     *
     * @param  array<string, mixed>  $payload
     * @return array{ok:bool,message:string,actions:array<int,array<string,mixed>>}
     */
    public function executeAction(Company $company, User $user, string $action, array $payload = []): array
    {
        $permissions = $this->userPermissions($company, $user);

        if ($action === 'refresh_forecast') {
            if (! ($permissions['treasury']['view'] || $permissions['accounting']['view'])) {
                return ['ok' => false, 'message' => 'Accès refusé : vous n’avez pas la permission de consulter la trésorerie.', 'actions' => []];
            }

            $forecast = $this->forecastService->forecast($company);
            $cur = $company->currency ?: 'XOF';
            $fmt = static fn (float $v): string => number_format($v, 0, ',', ' ') . ' ' . $cur;

            $lines = [
                "### Prévisionnel de trésorerie actualisé ({$company->name})",
                "- Solde actuel (Classe 5) : **{$fmt((float) $forecast['current_cash'])}**",
                "- Masse salariale mensuelle estimée : **{$fmt((float) $forecast['monthly_payroll_estimate'])}**",
                '',
            ];
            foreach ($forecast['horizons'] as $h) {
                $lines[] = "- **À {$h['horizon_days']} jours ({$h['target_date']})** : entrées +{$fmt((float) $h['expected_inflows'])}, sorties -{$fmt((float) $h['expected_payables'] + (float) $h['expected_payroll'] + (float) $h['expected_taxes'])} → solde projeté **{$fmt((float) $h['projected_balance'])}**";
            }

            return [
                'ok' => true,
                'message' => implode("\n", $lines),
                'actions' => [['label' => 'Ouvrir Prévisionnel 30/60/90j', 'type' => 'navigate', 'href' => '/operations/suite?tab=forecast']],
            ];
        }

        if ($action === 'sync_overtime') {
            if (! $permissions['payroll']['edit']) {
                return ['ok' => false, 'message' => 'Accès refusé : vous n’avez pas le droit d’édition sur le module Paie.', 'actions' => []];
            }

            $period = isset($payload['period']) && preg_match('/^\d{4}-\d{2}$/', (string) $payload['period'])
                ? (string) $payload['period']
                : now()->format('Y-m');
            $start = Carbon::parse($period . '-01')->startOfMonth()->toDateString();
            $end = Carbon::parse($period . '-01')->endOfMonth()->toDateString();

            $totals = DB::table('time_entries')
                ->where('company_id', $company->id)
                ->whereBetween('work_date', [$start, $end])
                ->groupBy('employee_id')
                ->select(
                    'employee_id',
                    DB::raw('SUM(overtime_15) as hs15'),
                    DB::raw('SUM(overtime_50) as hs50'),
                    DB::raw('SUM(overtime_75) as hs75'),
                    DB::raw('SUM(overtime_100) as hs100'),
                )
                ->get();

            $created = 0;
            $map = [
                'hs15' => ['HS15', 'Heures sup. 15%'],
                'hs50' => ['HS50', 'Heures sup. 50%'],
                'hs75' => ['HS75', 'Heures sup. 75%'],
                'hs100' => ['HS100', 'Heures sup. 100%'],
            ];
            foreach ($totals as $row) {
                foreach ($map as $col => [$code, $name]) {
                    $qty = (float) $row->{$col};
                    if ($qty <= 0) {
                        continue;
                    }
                    $item = PayItem::firstOrCreate(
                        ['company_id' => $company->id, 'code' => $code],
                        ['name' => $name, 'type' => 'earning', 'is_taxable' => true, 'is_social' => true, 'is_active' => true],
                    );
                    PayrollVariable::updateOrCreate(
                        ['company_id' => $company->id, 'employee_id' => $row->employee_id, 'pay_item_id' => $item->id, 'effective_date' => $end],
                        ['quantity' => $qty, 'amount' => 0, 'description' => "Import pointage {$period} ({$qty}h)"],
                    );
                    $created++;
                }
            }

            return [
                'ok' => true,
                'message' => "Synchronisation terminée pour **{$period}** : **{$created}** variable(s) d’heures supplémentaires injectée(s) en paie.",
                'actions' => [['label' => 'Voir la Suite Paie & RH', 'type' => 'navigate', 'href' => '/paie/suite-ci?tab=pointage']],
            ];
        }

        if ($action === 'generate_deadlines') {
            if (! ($permissions['tax']['create'] || $permissions['tax']['edit'])) {
                return ['ok' => false, 'message' => 'Accès refusé : vous n’avez pas les droits de création/édition sur le module Fiscalité.', 'actions' => []];
            }

            $year = now()->year;
            $count = app(FiscalCalendarService::class)->generateForCompany($company, $year);

            return [
                'ok' => true,
                'message' => "Calendrier fiscal **{$year}** actualisé pour {$company->name} (**{$count}** échéance(s) vérifiée(s)/générée(s)).",
                'actions' => [['label' => 'Ouvrir Échéancier fiscal', 'type' => 'navigate', 'href' => '/fiscalite/echeancier']],
            ];
        }

        return ['ok' => false, 'message' => 'Action non reconnue ou non autorisée.', 'actions' => []];
    }

    /**
     * Collecte uniquement les agrégats et détails des modules autorisés pour l'utilisateur.
     *
     * @param  array<string, array{view:bool,create:bool,edit:bool,delete:bool}>|null  $permissions
     * @return array<string, mixed>
     */
    public function buildCompanyContext(Company $company, ?User $user = null, ?array $permissions = null): array
    {
        $perms = $permissions ?? $this->userPermissions($company, $user);
        $cid = $company->id;
        $today = now()->toDateString();

        $ctx = [
            'currency' => $company->currency ?: 'XOF',
            'tax_regime' => $company->tax_regime ?: 'Non défini',
            'as_of' => $today,
            'cash' => 0.0,
            'revenue' => 0.0,
            'expenses' => 0.0,
            'net_result' => 0.0,
            'receivables' => 0.0,
            'payables' => 0.0,
            'overdue_taxes' => 0,
            'unposted_payrolls' => 0,
            'employees_active' => 0,
            'ocr_anomalies' => 0,
            'details' => [],
        ];

        try {
            if (($perms['accounting']['view'] || $perms['treasury']['view'] || $perms['reports']['view'])
                && Schema::hasTable('journal_items') && Schema::hasTable('journal_entries')) {
                $ctx['cash'] = round((float) DB::table('journal_items')
                    ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
                    ->join('accounts', 'journal_items.account_id', '=', 'accounts.id')
                    ->where('journal_entries.company_id', $cid)
                    ->where('journal_entries.status', 'posted')
                    ->where('accounts.class_number', 5)
                    ->sum(DB::raw('journal_items.debit - journal_items.credit')), 2);

                if ($perms['accounting']['view'] || $perms['reports']['view']) {
                    $ctx['revenue'] = round((float) DB::table('journal_items')
                        ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
                        ->join('accounts', 'journal_items.account_id', '=', 'accounts.id')
                        ->where('journal_entries.company_id', $cid)
                        ->where('journal_entries.status', 'posted')
                        ->where('accounts.class_number', 7)
                        ->sum(DB::raw('journal_items.credit - journal_items.debit')), 2);

                    $ctx['expenses'] = round((float) DB::table('journal_items')
                        ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
                        ->join('accounts', 'journal_items.account_id', '=', 'accounts.id')
                        ->where('journal_entries.company_id', $cid)
                        ->where('journal_entries.status', 'posted')
                        ->where('accounts.class_number', 6)
                        ->sum(DB::raw('journal_items.debit - journal_items.credit')), 2);

                    $ctx['net_result'] = round($ctx['revenue'] - $ctx['expenses'], 2);

                    $ctx['details']['draft_entries_count'] = DB::table('journal_entries')
                        ->where('company_id', $cid)
                        ->where('status', 'draft')
                        ->count();

                    $ctx['details']['recent_entries'] = DB::table('journal_entries')
                        ->where('company_id', $cid)
                        ->orderByDesc('entry_date')
                        ->orderByDesc('id')
                        ->limit(5)
                        ->get(['reference', 'entry_date', 'description', 'status', 'total_debit'])
                        ->map(fn ($r) => (array) $r)
                        ->all();
                }
            }

            if ($perms['sales']['view'] && Schema::hasTable('sales_invoices')) {
                $ctx['receivables'] = round((float) DB::table('sales_invoices')
                    ->where('company_id', $cid)
                    ->whereNotIn('status', ['paid', 'cancelled'])
                    ->sum(DB::raw('total_ttc - amount_paid')), 2);

                $ctx['details']['unpaid_sales'] = DB::table('sales_invoices')
                    ->join('clients', 'sales_invoices.client_id', '=', 'clients.id')
                    ->where('sales_invoices.company_id', $cid)
                    ->whereNotIn('sales_invoices.status', ['paid', 'cancelled'])
                    ->orderBy('sales_invoices.due_date')
                    ->limit(5)
                    ->get([
                        'sales_invoices.reference',
                        'clients.name as client',
                        'sales_invoices.due_date',
                        DB::raw('(sales_invoices.total_ttc - sales_invoices.amount_paid) as remaining'),
                    ])
                    ->map(fn ($r) => (array) $r)
                    ->all();
            }

            if ($perms['purchasing']['view'] && Schema::hasTable('purchase_invoices')) {
                $ctx['payables'] = round((float) DB::table('purchase_invoices')
                    ->where('company_id', $cid)
                    ->whereNotIn('status', ['paid', 'cancelled'])
                    ->sum(DB::raw('total_ttc - amount_paid')), 2);

                $ctx['details']['unpaid_purchases'] = DB::table('purchase_invoices')
                    ->join('suppliers', 'purchase_invoices.supplier_id', '=', 'suppliers.id')
                    ->where('purchase_invoices.company_id', $cid)
                    ->whereNotIn('purchase_invoices.status', ['paid', 'cancelled'])
                    ->orderBy('purchase_invoices.due_date')
                    ->limit(5)
                    ->get([
                        'purchase_invoices.reference',
                        'suppliers.name as supplier',
                        'purchase_invoices.due_date',
                        DB::raw('(purchase_invoices.total_ttc - purchase_invoices.amount_paid) as remaining'),
                    ])
                    ->map(fn ($r) => (array) $r)
                    ->all();
            }

            if ($perms['tax']['view'] && Schema::hasTable('fiscal_deadlines')) {
                $ctx['overdue_taxes'] = DB::table('fiscal_deadlines')
                    ->where('company_id', $cid)
                    ->where('status', 'pending')
                    ->where('deadline_date', '<', $today)
                    ->count();

                $ctx['details']['upcoming_deadlines'] = DB::table('fiscal_deadlines')
                    ->where('company_id', $cid)
                    ->where('status', 'pending')
                    ->orderBy('deadline_date')
                    ->limit(5)
                    ->get(['name', 'deadline_date'])
                    ->map(fn ($r) => (array) $r)
                    ->all();
            }

            if ($perms['payroll']['view'] && Schema::hasTable('pay_runs')) {
                $ctx['unposted_payrolls'] = DB::table('pay_runs')
                    ->where('company_id', $cid)
                    ->whereIn('status', ['calculated', 'validated'])
                    ->whereNull('accounting_entry_id')
                    ->count();

                $ctx['details']['pending_payruns'] = DB::table('pay_runs')
                    ->where('company_id', $cid)
                    ->whereIn('status', ['draft', 'calculated', 'validated'])
                    ->orderByDesc('period_start')
                    ->limit(5)
                    ->get(['id', 'name', 'status', 'period_start', 'period_end'])
                    ->map(fn ($r) => (array) $r)
                    ->all();
            }

            if (($perms['hr']['view'] || $perms['payroll']['view']) && Schema::hasTable('employees')) {
                $ctx['employees_active'] = DB::table('employees')
                    ->where('company_id', $cid)
                    ->where('status', 'active')
                    ->count();
            }

            if ($perms['hr']['view'] && Schema::hasTable('leaves')) {
                $ctx['details']['pending_leaves'] = DB::table('leaves')
                    ->where('company_id', $cid)
                    ->where('status', 'pending')
                    ->count();
            }

            if ($perms['inventory']['view'] && Schema::hasTable('stock_items')) {
                $ctx['details']['low_stock_items'] = DB::table('stock_items')
                    ->where('company_id', $cid)
                    ->whereColumn('quantity_on_hand', '<=', 'reorder_threshold')
                    ->limit(5)
                    ->get(['code', 'name', 'quantity_on_hand', 'reorder_threshold'])
                    ->map(fn ($r) => (array) $r)
                    ->all();
            }

            if ($perms['treasury']['view'] && Schema::hasTable('bank_statement_lines') && Schema::hasTable('bank_statements')) {
                $ctx['details']['unmatched_bank_lines'] = DB::table('bank_statement_lines')
                    ->join('bank_statements', 'bank_statement_lines.bank_statement_id', '=', 'bank_statements.id')
                    ->where('bank_statements.company_id', $cid)
                    ->where('bank_statement_lines.status', '!=', 'matched')
                    ->count();
            }

            if ($perms['accounting']['view'] && Schema::hasTable('invoice_ocr_scans')) {
                $ctx['ocr_anomalies'] = DB::table('invoice_ocr_scans')
                    ->where('company_id', $cid)
                    ->where('duplicate_warning', true)
                    ->count();
            }
        } catch (\Throwable $e) {
            Log::warning('AI context aggregation failed', ['company_id' => $cid, 'exception' => $e->getMessage()]);
        }

        return $ctx;
    }

    /**
     * Propose des actions concrètes et navigations adaptées à la question et aux droits de l'utilisateur.
     *
     * @param  array<string, array{view:bool,create:bool,edit:bool,delete:bool}>  $perms
     * @param  array<string, mixed>  $ctx
     * @return array<int, array<string, mixed>>
     */
    private function suggestActions(string $question, array $perms, array $ctx): array
    {
        $q = mb_strtolower($question);
        $actions = [];

        if (str_contains($q, 'trésor') || str_contains($q, 'tresor') || str_contains($q, 'cash') || str_contains($q, 'prévision')) {
            if ($perms['treasury']['view'] || $perms['accounting']['view']) {
                $actions[] = ['label' => 'Calculer le prévisionnel 30/60/90j', 'type' => 'execute', 'action' => 'refresh_forecast'];
                $actions[] = ['label' => 'Ouvrir Trésorerie', 'type' => 'navigate', 'href' => '/tresorerie'];
            }
            if ($perms['cash']['view']) {
                $actions[] = ['label' => 'Ouvrir Caisse', 'type' => 'navigate', 'href' => '/caisse'];
            }
        } elseif (str_contains($q, 'paie') || str_contains($q, 'salair') || str_contains($q, 'heure') || str_contains($q, 'cnps') || str_contains($q, 'fdfp') || str_contains($q, '301')) {
            if ($perms['payroll']['view']) {
                $actions[] = ['label' => 'Ouvrir la Paie', 'type' => 'navigate', 'href' => '/paie'];
                $actions[] = ['label' => 'Suite Paie & RH (CI)', 'type' => 'navigate', 'href' => '/paie/suite-ci'];
            }
            if ($perms['payroll']['edit']) {
                $actions[] = ['label' => 'Synchroniser HS du mois en paie', 'type' => 'execute', 'action' => 'sync_overtime'];
            }
        } elseif (str_contains($q, 'fisc') || str_contains($q, 'impôt') || str_contains($q, 'impot') || str_contains($q, 'tva') || str_contains($q, 'échéance')) {
            if ($perms['tax']['view']) {
                $actions[] = ['label' => 'Ouvrir Fiscalité', 'type' => 'navigate', 'href' => '/fiscalite'];
            }
            if ($perms['tax']['create'] || $perms['tax']['edit']) {
                $actions[] = ['label' => 'Générer échéances fiscales', 'type' => 'execute', 'action' => 'generate_deadlines'];
            }
        } elseif (str_contains($q, 'vente') || str_contains($q, 'client') || str_contains($q, 'facture') || str_contains($q, 'fne') || str_contains($q, 'portail')) {
            if ($perms['sales']['view']) {
                $actions[] = ['label' => 'Ouvrir Ventes', 'type' => 'navigate', 'href' => '/ventes'];
                $actions[] = ['label' => 'Certification FNE & Portail Client', 'type' => 'navigate', 'href' => '/operations/suite?tab=fne'];
            }
            if ($perms['purchasing']['view']) {
                $actions[] = ['label' => 'Ouvrir Achats', 'type' => 'navigate', 'href' => '/achats'];
            }
        } elseif (str_contains($q, 'stock') || str_contains($q, 'inventaire')) {
            if ($perms['inventory']['view']) {
                $actions[] = ['label' => 'Ouvrir Stock & Inventaire', 'type' => 'navigate', 'href' => '/stock'];
                $actions[] = ['label' => 'Inventaire physique mobile', 'type' => 'navigate', 'href' => '/operations/suite?tab=inventaire'];
            }
        } elseif (str_contains($q, 'lettr') || str_contains($q, 'clôtur') || str_contains($q, 'fec') || str_contains($q, 'liasse') || str_contains($q, 'syscohada') || str_contains($q, 'compta') || str_contains($q, 'écriture') || str_contains($q, 'ecriture')) {
            if ($perms['accounting']['view']) {
                $actions[] = ['label' => 'Conformité SYSCOHADA', 'type' => 'navigate', 'href' => '/comptabilite/conformite'];
                $actions[] = ['label' => 'Grand Livre', 'type' => 'navigate', 'href' => '/comptabilite/grand-livre'];
            }
            if ($perms['accounting']['create']) {
                $actions[] = ['label' => 'Nouvelle écriture', 'type' => 'navigate', 'href' => '/comptabilite/ecritures/nouvelle'];
            }
        } else {
            // Actions générales pertinentes selon les droits de l'utilisateur
            if ($perms['accounting']['view']) {
                $actions[] = ['label' => 'Conformité SYSCOHADA', 'type' => 'navigate', 'href' => '/comptabilite/conformite'];
            }
            if ($perms['treasury']['view'] || $perms['accounting']['view']) {
                $actions[] = ['label' => 'Prévisionnel 30/60/90j', 'type' => 'execute', 'action' => 'refresh_forecast'];
            }
            if ($perms['sales']['view']) {
                $actions[] = ['label' => 'Ventes & Clients', 'type' => 'navigate', 'href' => '/ventes'];
            }
            if ($perms['payroll']['view']) {
                $actions[] = ['label' => 'Paie & Suite CI', 'type' => 'navigate', 'href' => '/paie'];
            }
        }

        return array_slice($actions, 0, 4);
    }

    /**
     * @param  array<string, array{view:bool,create:bool,edit:bool,delete:bool}>  $perms
     * @return array<string, mixed>
     */
    private function buildSystemPrompt(Company $company, array $context, array $perms): string
    {
        $allowedModules = collect($perms)
            ->filter(fn ($p) => $p['view'] || $p['create'] || $p['edit'] || $p['delete'])
            ->map(function ($p, $mod) {
                $rights = array_keys(array_filter($p));

                return "{$mod} (" . implode('/', $rights) . ')';
            })
            ->values()
            ->implode(', ');

        $json = json_encode($context, JSON_UNESCAPED_UNICODE);

        return "Tu es l'assistant IA expert de Fiducia Africa Finance (SYSCOHADA, Paie/Fiscalité Côte d'Ivoire & UEMOA).\n"
            . "Entreprise active : {$company->name}.\n"
            . "Droits de l'utilisateur connecté : " . ($allowedModules ?: 'lecture restreinte (Portail Employé /mon-espace)') . ".\n"
            . "Données temps réel autorisées (JSON) : {$json}.\n"
            . "Règles strictes :\n"
            . "- Réponds en français structuré (titres ###, listes à puces -, gras **...**).\n"
            . "- Ne révèle JAMAIS d'informations ou de menus pour un module où l'utilisateur n'a pas `view`.\n"
            . "- Base tous les chiffres exclusivement sur le JSON ci-dessus.\n"
            . "- Guide l'utilisateur étape par étape sur le fonctionnement du système selon ses droits.";
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, array{view:bool,create:bool,edit:bool,delete:bool}>  $perms
     */
    private function localGroundedReply(Company $company, array $ctx, array $perms, string $question): string
    {
        $q = mb_strtolower($question);
        $fmt = static fn (float $v): string => number_format($v, 0, ',', ' ') . ' ' . $ctx['currency'];

        // 1. Aide / guide sur les droits et le fonctionnement du système
        if (str_contains($q, 'droit') || str_contains($q, 'accès') || str_contains($q, 'acces') || str_contains($q, 'comment') || str_contains($q, 'aide') || str_contains($q, 'guide') || str_contains($q, 'fonction')) {
            $lines = ["### Guide personnalisé selon vos droits ({$company->name})"];
            if ($perms['accounting']['view']) {
                $lines[] = "- **Comptabilité" . ($perms['accounting']['create'] ? ' (lecture + création)' : ' (lecture)') . "** : saisissez des écritures (`/comptabilite/ecritures/nouvelle`), consultez le **Grand Livre** (`/comptabilite/grand-livre`), ou gérez le lettrage 411/401, la clôture `AN`, la Liasse SYSCOHADA et le FEC (`/comptabilite/conformite`).";
            }
            if ($perms['sales']['view']) {
                $lines[] = "- **Ventes & Clients** : devis, factures, règlements (`/ventes`), certification FNE & lien portail client (`/operations/suite`).";
            }
            if ($perms['purchasing']['view']) {
                $lines[] = "- **Achats & Fournisseurs** : commandes, factures fournisseurs, règlements (`/achats`) et analyse OCR des factures (`/pilotage?tab=ocr`).";
            }
            if ($perms['payroll']['view'] || $perms['hr']['view']) {
                $lines[] = "- **RH & Paie** : employés, congés (`/hr`), périodes de paie & OD (`/paie`), pointage HS, prêts 421, STC et états DISA/CNPS/FDFP/301 (`/paie/suite-ci`).";
            }
            if ($perms['tax']['view']) {
                $lines[] = "- **Fiscalité** : TVA, ITS, échéancier fiscal (`/fiscalite`).";
            }
            if ($perms['treasury']['view'] || $perms['cash']['view']) {
                $lines[] = "- **Trésorerie & Caisse** : rapprochement bancaire (`/tresorerie`), caisse (`/caisse`) et prévisionnel 30/60/90j (`/operations/suite`).";
            }
            if ($perms['inventory']['view']) {
                $lines[] = "- **Stock & Inventaire** : articles, lots, mouvements (`/stock`) et inventaire physique mobile (`/operations/suite?tab=inventaire`).";
            }
            $lines[] = "- **Portail Employé** : consultez vos bulletins PDF et vos congés sur `/mon-espace`.";

            return implode("\n", $lines);
        }

        // 2. Trésorerie & Prévisionnel
        if (str_contains($q, 'trésor') || str_contains($q, 'tresor') || str_contains($q, 'cash') || str_contains($q, 'banque') || str_contains($q, 'prévision')) {
            if (! ($perms['treasury']['view'] || $perms['accounting']['view'] || $perms['cash']['view'])) {
                return "Vous n’avez pas les droits d’accès aux modules **Trésorerie**, **Caisse** ou **Comptabilité** pour consulter ces soldes.";
            }

            $projected = (float) $ctx['cash'] + (float) $ctx['receivables'] - (float) $ctx['payables'];
            $unmatched = (int) ($ctx['details']['unmatched_bank_lines'] ?? 0);

            return "### Situation de trésorerie ({$company->name})\n"
                . "- Solde de trésorerie validé (Classe 5) : **{$fmt((float) $ctx['cash'])}**\n"
                . ($perms['sales']['view'] ? "- Créances clients à encaisser : **{$fmt((float) $ctx['receivables'])}**\n" : '')
                . ($perms['purchasing']['view'] ? "- Dettes fournisseurs à régler : **{$fmt((float) $ctx['payables'])}**\n" : '')
                . "- Position nette projetée : **{$fmt($projected)}**\n"
                . "- Lignes bancaires non rapprochées : **{$unmatched}**\n\n"
                . "Cliquez sur **Calculer le prévisionnel 30/60/90j** ci-dessous pour obtenir la projection détaillée.";
        }

        // 3. Ventes / Clients / Factures impayées
        if (str_contains($q, 'vente') || str_contains($q, 'client') || str_contains($q, 'créance') || str_contains($q, 'creance') || str_contains($q, 'impay')) {
            if (! $perms['sales']['view']) {
                return "Vous n’avez pas l’autorisation de consulter le module **Ventes**.";
            }
            $rows = $ctx['details']['unpaid_sales'] ?? [];
            $lines = [
                "### Créances clients ({$company->name})",
                "- Total à encaisser : **{$fmt((float) $ctx['receivables'])}**",
            ];
            if ($rows === []) {
                $lines[] = "- Aucune facture client impayée pour le moment.";
            } else {
                $lines[] = "\n**Factures clients en attente :**";
                foreach ($rows as $r) {
                    $lines[] = "- **{$r['reference']}** ({$r['client']}) — reste **{$fmt((float) $r['remaining'])}**" . ($r['due_date'] ? " (échéance {$r['due_date']})" : '');
                }
            }

            return implode("\n", $lines);
        }

        // 4. Achats / Fournisseurs
        if (str_contains($q, 'achat') || str_contains($q, 'fournisseur') || str_contains($q, 'dette')) {
            if (! $perms['purchasing']['view']) {
                return "Vous n’avez pas l’autorisation de consulter le module **Achats**.";
            }
            $rows = $ctx['details']['unpaid_purchases'] ?? [];
            $lines = [
                "### Dettes fournisseurs ({$company->name})",
                "- Total à régler : **{$fmt((float) $ctx['payables'])}**",
            ];
            if ($rows === []) {
                $lines[] = "- Aucune facture fournisseur impayée.";
            } else {
                foreach ($rows as $r) {
                    $lines[] = "- **{$r['reference']}** ({$r['supplier']}) — reste **{$fmt((float) $r['remaining'])}**";
                }
            }

            return implode("\n", $lines);
        }

        // 5. Paie & RH
        if (str_contains($q, 'paie') || str_contains($q, 'salair') || str_contains($q, 'employ') || str_contains($q, 'congé') || str_contains($q, 'cnps') || str_contains($q, 'fdfp') || str_contains($q, '301')) {
            if (! ($perms['payroll']['view'] || $perms['hr']['view'])) {
                return "Vous n’avez pas accès aux modules **Paie / RH**. Vous pouvez toutefois consulter vos propres bulletins et congés dans **Mon espace employé** (`/mon-espace`).";
            }
            $pendingRuns = $ctx['details']['pending_payruns'] ?? [];
            $pendingLeaves = (int) ($ctx['details']['pending_leaves'] ?? 0);
            $lines = [
                "### Situation RH & Paie ({$company->name})",
                "- Effectif actif : **{$ctx['employees_active']} salarié(s)**",
                "- Périodes de paie à comptabiliser : **{$ctx['unposted_payrolls']}**",
                "- Demandes de congés en attente : **{$pendingLeaves}**",
            ];
            foreach ($pendingRuns as $pr) {
                $lines[] = "- Période **{$pr['name']}** ({$pr['status']})";
            }

            return implode("\n", $lines);
        }

        // 6. Fiscalité
        if (str_contains($q, 'fisc') || str_contains($q, 'impôt') || str_contains($q, 'impot') || str_contains($q, 'tva') || str_contains($q, 'its') || str_contains($q, 'échéance')) {
            if (! $perms['tax']['view']) {
                return "Vous n’avez pas l’autorisation de consulter le module **Fiscalité**.";
            }
            $deadlines = $ctx['details']['upcoming_deadlines'] ?? [];
            $lines = [
                "### Situation fiscale ({$company->name})",
                "- Régime fiscal : **{$ctx['tax_regime']}**",
                "- Échéances en retard : **{$ctx['overdue_taxes']}**",
            ];
            foreach ($deadlines as $d) {
                $lines[] = "- **{$d['name']}** — échéance **{$d['deadline_date']}**";
            }

            return implode("\n", $lines);
        }

        // 7. Stock & Inventaire
        if (str_contains($q, 'stock') || str_contains($q, 'inventaire') || str_contains($q, 'rupture')) {
            if (! $perms['inventory']['view']) {
                return "Vous n’avez pas l’autorisation de consulter le module **Stock & Inventaire**.";
            }
            $low = $ctx['details']['low_stock_items'] ?? [];
            $lines = ["### Alertes de stock ({$company->name})"];
            if ($low === []) {
                $lines[] = "- Aucun article sous le seuil d’alerte.";
            } else {
                foreach ($low as $it) {
                    $lines[] = "- **{$it['code']} — {$it['name']}** : quantité **{$it['quantity_on_hand']}** (seuil {$it['reorder_threshold']})";
                }
            }

            return implode("\n", $lines);
        }

        // 8. Comptabilité & SYSCOHADA
        if (str_contains($q, 'lettr') || str_contains($q, 'clôtur') || str_contains($q, 'fec') || str_contains($q, 'liasse') || str_contains($q, 'syscohada') || str_contains($q, 'compta') || str_contains($q, 'écriture') || str_contains($q, 'ecriture')) {
            if (! $perms['accounting']['view']) {
                return "Vous n’avez pas l’autorisation de consulter le module **Comptabilité**.";
            }
            $drafts = (int) ($ctx['details']['draft_entries_count'] ?? 0);

            return "### Comptabilité & Conformité SYSCOHADA ({$company->name})\n"
                . "- Produits (Cl. 7) : **{$fmt((float) $ctx['revenue'])}** · Charges (Cl. 6) : **{$fmt((float) $ctx['expenses'])}**\n"
                . "- Résultat net : **{$fmt((float) $ctx['net_result'])}**\n"
                . "- Écritures en brouillon : **{$drafts}**\n\n"
                . "Utilisez les raccourcis ci-dessous pour accéder au lettrage 411/401, à la balance âgée, à la clôture `AN`, à la liasse SYSCOHADA ou à l’export FEC.";
        }

        // 9. Synthèse générale filtrée selon les droits
        $lines = ["### Synthèse en direct — {$company->name} (au {$ctx['as_of']})"];
        if ($perms['accounting']['view'] || $perms['treasury']['view']) {
            $lines[] = "- Trésorerie (Cl. 5) : **{$fmt((float) $ctx['cash'])}**";
        }
        if ($perms['accounting']['view'] || $perms['reports']['view']) {
            $lines[] = "- Chiffre d’affaires (Cl. 7) : **{$fmt((float) $ctx['revenue'])}**";
            $lines[] = "- Charges (Cl. 6) : **{$fmt((float) $ctx['expenses'])}**";
            $lines[] = "- Résultat net estimé : **{$fmt((float) $ctx['net_result'])}**";
        }
        if ($perms['sales']['view']) {
            $lines[] = "- Créances clients à encaisser : **{$fmt((float) $ctx['receivables'])}**";
        }
        if ($perms['purchasing']['view']) {
            $lines[] = "- Dettes fournisseurs à régler : **{$fmt((float) $ctx['payables'])}**";
        }
        if ($perms['tax']['view']) {
            $lines[] = "- Échéances fiscales en retard : **{$ctx['overdue_taxes']}**";
        }
        if ($perms['payroll']['view']) {
            $lines[] = "- Paies à comptabiliser : **{$ctx['unposted_payrolls']}**";
        }
        $lines[] = "\nPosez-moi une question précise (ex. *factures impayées*, *trésorerie*, *paie*, *stock*, *comment faire un lettrage*) ou utilisez un raccourci ci-dessous.";

        return implode("\n", $lines);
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

        return ['provider' => 'local-grounded', 'model' => 'fiducia-analyst-v2'];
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
}
