<?php
namespace App\Modules\System\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalItem;
use App\Modules\Hr\Models\Employee;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Sales\Models\Client;
use App\Modules\System\Models\ExchangeRate;
use App\Modules\System\Services\AlertService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SystemController extends Controller
{
    protected function company(Request $request): Company
    { return $this->currentCompany($request); }

    /* ===== MULTI-DEVISES ===== */
    public function currencies(Request $request)
    {
        $company = $this->company($request);
        abort_unless($this->canAccessCompanyModule($request, $company, 'accounting', 'can_view'), 403);
        $rates = ExchangeRate::where(fn($q)=>$q->whereNull('company_id')->orWhere('company_id',$company->id))
            ->orderByDesc('effective_from')->get()
            ->map(fn($r)=>['id'=>$r->id,'currency_code'=>$r->currency_code,'currency_name'=>$r->currency_name,'rate_to_base'=>(float)$r->rate_to_base,'effective_from'=>$r->effective_from->toDateString(),'is_active'=>(bool)$r->is_active]);
        return Inertia::render('System/Currencies', ['rates'=>$rates]);
    }
    public function storeRate(Request $request)
    {
        $company = $this->company($request);
        abort_unless($this->canAccessCompanyModule($request, $company, 'accounting', 'can_create'), 403);
        $d=$request->validate(['currency_code'=>'required|string|max:10','currency_name'=>'nullable|string','rate_to_base'=>'required|numeric|min:0','effective_from'=>'required|date']);
        ExchangeRate::create(array_merge($d,['company_id'=>$company->id,'is_active'=>true]));
        return back()->with('success','Taux ajouté.');
    }
    public function destroyRate(Request $request, ExchangeRate $rate)
    {
        $company = $this->company($request);
        abort_unless($this->canAccessCompanyModule($request, $company, 'accounting', 'can_delete'), 403);
        if (! $rate->company_id && ! $request->user()->isSuperAdmin()) abort(403);
        if ($rate->company_id && $rate->company_id !== $company->id) abort(403);
        $rate->delete();
        return back()->with('success','Taux supprimé.');
    }

    /* ===== NOTIFICATIONS / ALERTES ===== */
    public function notifications(Request $request)
    {
        $company = $this->company($request);
        $alerts = app(AlertService::class)->build($company);
        $user = $request->user();

        $dbNotifications = $user->notifications()
            ->latest()
            ->limit(200)
            ->get(['id', 'data', 'read_at', 'created_at']);

        $byKey = [];
        foreach ($dbNotifications as $item) {
            $key = is_array($item->data) ? ($item->data['key'] ?? null) : null;
            if ($key && ! isset($byKey[$key])) {
                $byKey[$key] = $item;
            }
        }

        $enrichedAlerts = collect($alerts)->map(function (array $alert) use ($byKey): array {
            $key = $alert['key'] ?? null;
            $match = $key && isset($byKey[$key]) ? $byKey[$key] : null;

            return array_merge($alert, [
                'notification_id' => $match?->id,
                'is_read' => $match ? $match->read_at !== null : false,
                'read_at' => $match?->read_at?->toIso8601String(),
                'created_at' => $match?->created_at?->toIso8601String(),
            ]);
        })->values()->all();

        $high = collect($enrichedAlerts)->where('severity', 'high')->count();
        $unreadCount = collect($enrichedAlerts)->where('is_read', false)->count();

        if ($request->expectsJson()) {
            return response()->json([
                'alerts' => $enrichedAlerts,
                'high_count' => $high,
                'unread_count' => $unreadCount,
            ]);
        }

        return Inertia::render('System/Notifications', [
            'alerts' => $enrichedAlerts,
            'high_count' => $high,
            'unread_count' => $unreadCount,
        ]);
    }

    public function markNotificationRead(Request $request, string $notification)
    {
        $item = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $item->markAsRead();

        return response()->json(['success' => true]);
    }

    public function markNotificationsRead(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['success' => true]);
    }

    public function audit(Request $request)
    {
        $company = $this->company($request);
        $this->authorizeAuditAccess($request, $company);

        $activities = $this->companyActivitiesQuery($company)
            ->latest()
            ->limit(200)
            ->get()
            ->map(fn ($activity) => [
                'id' => $activity->id,
                'description' => $activity->description,
                'log_name' => $activity->log_name,
                'causer' => $activity->causer?->name ?? 'Système',
                'subject_type' => class_basename((string) $activity->subject_type),
                'created_at' => $activity->created_at?->toISOString(),
                'properties' => $activity->properties?->toArray() ?? [],
            ]);

        return Inertia::render('System/Audit', ['activities' => $activities]);
    }

    public function exportAudit(Request $request): StreamedResponse
    {
        $company = $this->company($request);
        $this->authorizeAuditAccess($request, $company);
        $activities = $this->companyActivitiesQuery($company)
            ->latest()
            ->limit(5000)
            ->get();

        return response()->streamDownload(function () use ($activities): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['date', 'acteur', 'evenement', 'objet', 'avant', 'apres'], ',', '"', '', "\r\n");
            foreach ($activities as $activity) {
                $properties = $activity->properties?->toArray() ?? [];
                fputcsv($output, [
                    $this->csvCell($activity->created_at?->toIso8601String() ?? ''),
                    $this->csvCell($activity->causer?->name ?? 'Système'),
                    $this->csvCell($activity->description ?? ''),
                    $this->csvCell(class_basename((string) $activity->subject_type)),
                    $this->csvCell(json_encode($properties['old'] ?? [], JSON_UNESCAPED_UNICODE)),
                    $this->csvCell(json_encode($properties['attributes'] ?? $properties, JSON_UNESCAPED_UNICODE)),
                ], ',', '"', '', "\r\n");
            }
            fclose($output);
        }, 'audit-' . now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /* ===== RECHERCHE GLOBALE (JSON) ===== */
    public function search(Request $request)
    {
        $q = $request->query('q');
        $company = $this->company($request);
        if (! is_string($q) || strlen(trim($q)) < 2) {
            return response()->json([]);
        }
        $normalized = mb_strtolower(trim($q));
        $like = '%' . $normalized . '%';
        $results = [];

        if ($this->canAccessCompanyModule($request, $company, 'hr', 'can_view')) {
            $employees = Employee::where('company_id', $company->id)
                ->where(fn ($w) => $w->whereRaw('LOWER(first_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(matricule) LIKE ?', [$like]))
                ->limit(5)->get();
            foreach ($employees as $e) {
                $results[] = ['group' => 'Employés', 'label' => $e->matricule . ' · ' . $e->full_name, 'link' => route('hr.employees.show', $e->id)];
            }
        }
        if ($this->canAccessCompanyModule($request, $company, 'sales', 'can_view')) {
            $clients = Client::where('company_id', $company->id)
                ->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(code) LIKE ?', [$like]))
                ->limit(5)->get();
            foreach ($clients as $c) {
                $results[] = ['group' => 'Clients', 'label' => $c->code . ' · ' . $c->name, 'link' => route('sales.index', ['tab' => 'clients'])];
            }
        }
        if ($this->canAccessCompanyModule($request, $company, 'purchasing', 'can_view')) {
            $suppliers = Supplier::where('company_id', $company->id)
                ->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(code) LIKE ?', [$like]))
                ->limit(5)->get();
            foreach ($suppliers as $s) {
                $results[] = ['group' => 'Fournisseurs', 'label' => $s->code . ' · ' . $s->name, 'link' => route('purchasing.index', ['tab' => 'suppliers'])];
            }
        }
        if ($this->canAccessCompanyModule($request, $company, 'accounting', 'can_view')) {
            $accounts = Account::where('company_id', $company->id)
                ->where(fn ($w) => $w->whereRaw('LOWER(number) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$like]))
                ->limit(5)->get();
            foreach ($accounts as $a) {
                $results[] = ['group' => 'Comptes', 'label' => $a->number . ' · ' . $a->name, 'link' => route('accounting.grand-livre', ['account_id' => $a->id])];
            }
        }

        return response()->json($results);
    }

    /* ===== IMPORTS ===== */
    public function importIndex(Request $request)
    {
        $company = $this->company($request);
        abort_unless(
            $this->canAccessCompanyModule($request, $company, 'hr', 'can_create')
            || $this->canAccessCompanyModule($request, $company, 'accounting', 'can_create'),
            403,
        );
        return Inertia::render('System/Import', ['lastImport'=>session('lastImport')]);
    }

    public function downloadImportTemplate(string $template): StreamedResponse
    {
        $templates = [
            'employees' => ['first_name', 'last_name', 'email', 'phone', 'hire_date'],
            'journal' => ['entry_date', 'journal_code', 'reference', 'description', 'account_number', 'debit', 'credit'],
            'accounts' => ['number', 'name', 'class', 'type'],
            'bank-statement' => ['date', 'reference', 'description', 'debit', 'credit'],
            'cash-transactions' => ['transaction_date', 'reference', 'description', 'type', 'amount'],
        ];

        abort_unless(isset($templates[$template]), 404);

        return response()->streamDownload(static function () use ($templates, $template): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                throw new \RuntimeException('Impossible de générer le modèle CSV.');
            }

            fputcsv($output, $templates[$template], ',', '"', '', "\r\n");
            fclose($output);
        }, "modele_{$template}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function importEmployees(Request $request)
    {
        $company = $this->company($request);
        abort_unless($this->canAccessCompanyModule($request, $company, 'hr', 'can_create'), 403);
        $request->validate(['file'=>'required|file|mimes:csv,txt|max:5120']);
        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $header = fgetcsv($handle); // first_name,last_name,email,phone,hire_date
        $created = 0; $errors = 0;
        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) < 2) { $errors++; continue; }
            try {
                $n = Employee::where('company_id',$company->id)->withTrashed()->count() + 1;
                Employee::create([
                    'company_id'=>$company->id,
                    'matricule'=>'EMP-'.now()->format('Y').'-'.str_pad($n,4,'0',STR_PAD_LEFT),
                    'first_name'=>$row[0]??'','last_name'=>$row[1]??'','email'=>$row[2]??null,'phone'=>$row[3]??null,
                    'hire_date'=>$row[4]??now()->toDateString(),'status'=>'active',
                ]);
                $created++;
            } catch (\Throwable $e) { $errors++; }
        }
        fclose($handle);
        return back()->with('lastImport', ['type'=>'employés','created'=>$created,'errors'=>$errors])
            ->with('success', "$created employé(s) importé(s), $errors erreur(s).");
    }

    public function importJournal(Request $request)
    {
        $company = $this->company($request);
        abort_unless($this->canAccessCompanyModule($request, $company, 'accounting', 'can_create'), 403);
        $request->validate(['file'=>'required|file|mimes:csv,txt|max:5120']);
        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $header = fgetcsv($handle); // entry_date,journal_code,reference,description,account_number,debit,credit
        $groups = [];
        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) < 7) continue;
            $groups[$row[2]][] = $row;
        }
        fclose($handle);
        $created = 0;
        foreach ($groups as $ref => $rows) {
            $first = $rows[0];
            $journal = Journal::where('company_id',$company->id)->where('code',$first[1])->first();
            if (!$journal) continue;
            $entry = JournalEntry::create(['company_id'=>$company->id,'journal_id'=>$journal->id,'entry_date'=>$first[0],'reference'=>$ref,'description'=>$first[3],'status'=>'draft']);
            foreach ($rows as $r) {
                $account = Account::where('company_id',$company->id)->where('number',$r[4])->first();
                if (!$account) continue;
                JournalItem::create(['journal_entry_id'=>$entry->id,'account_id'=>$account->id,'debit'=>(float)$r[5],'credit'=>(float)$r[6],'description'=>$r[3]]);
            }
            $created++;
        }
        return back()->with('success', "$created écriture(s) importée(s) en brouillon.");
    }

    /**
     * Affiche la page de recherche globale
     */
    public function searchPage(Request $request)
    {
        return Inertia::render('System/Search');
    }

    /**
     * API JSON pour l'autocomplétion de recherche
     */
    public function searchJson(Request $request)
    {
        return $this->search($request);
    }

    private function authorizeAuditAccess(Request $request, Company $company): void
    {
        $user = $request->user();
        $isAuditor = $user && $user->hasRole('auditor');
        abort_unless(
            $this->isTenantAdmin($request, $company) || $isAuditor,
            403,
            'Accès au journal d’audit réservé aux administrateurs et auditeurs.',
        );
    }

    private function companyActivitiesQuery(Company $company)
    {
        $subjectModels = [
            \App\Modules\Hr\Models\Employee::class,
            \App\Modules\Hr\Models\Leave::class,
            \App\Modules\Payroll\Models\PayRun::class,
            \App\Modules\Treasury\Models\BankStatement::class,
            \App\Modules\Treasury\Models\BankStatementLine::class,
            \App\Modules\Sales\Models\SalesInvoice::class,
            \App\Modules\Purchasing\Models\PurchaseInvoice::class,
            \App\Modules\Accounting\Models\AccountingEntry::class,
            \App\Modules\Accounting\Models\JournalEntry::class,
        ];

        return \Spatie\Activitylog\Models\Activity::query()
            ->where(function ($query) use ($company, $subjectModels): void {
                $query->where('properties->company_id', $company->id)
                    ->orWhere('properties->company_id', (string) $company->id)
                    ->orWhere(function ($companySubject) use ($company): void {
                        $companySubject->where('subject_type', Company::class)
                            ->where('subject_id', $company->id);
                    });

                foreach ($subjectModels as $modelClass) {
                    if (! class_exists($modelClass)) {
                        continue;
                    }
                    $query->orWhere(function ($subjectQuery) use ($modelClass, $company): void {
                        $subjectQuery->where('subject_type', $modelClass)
                            ->whereIn('subject_id', $modelClass::query()->where('company_id', $company->id)->select('id'));
                    });
                }
            });
    }

    private function csvCell(mixed $value): string
    {
        $text = (string) ($value ?? '');
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $text;
        }

        return $text;
    }
}
