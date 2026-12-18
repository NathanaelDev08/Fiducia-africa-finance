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
        $rates = ExchangeRate::where(fn($q)=>$q->whereNull('company_id')->orWhere('company_id',$this->company($request)->id))
            ->orderByDesc('effective_from')->get()
            ->map(fn($r)=>['id'=>$r->id,'currency_code'=>$r->currency_code,'currency_name'=>$r->currency_name,'rate_to_base'=>(float)$r->rate_to_base,'effective_from'=>$r->effective_from->toDateString(),'is_active'=>(bool)$r->is_active]);
        return Inertia::render('System/Currencies', ['rates'=>$rates]);
    }
    public function storeRate(Request $request)
    {
        $d=$request->validate(['currency_code'=>'required|string|max:10','currency_name'=>'nullable|string','rate_to_base'=>'required|numeric|min:0','effective_from'=>'required|date']);
        ExchangeRate::create(array_merge($d,['company_id'=>$this->company($request)->id,'is_active'=>true]));
        return back()->with('success','Taux ajouté.');
    }
    public function destroyRate(Request $request, ExchangeRate $rate){ if ($rate->company_id && $rate->company_id !== $this->company($request)->id) abort(403); $rate->delete(); return back()->with('success','Taux supprimé.'); }

    /* ===== NOTIFICATIONS / ALERTES ===== */
    public function notifications(Request $request)
    {
        $alerts = app(AlertService::class)->build($this->company($request));
        $high = collect($alerts)->where('severity','high')->count();

        if ($request->expectsJson()) {
            return response()->json([
                'alerts' => $alerts,
                'high_count' => $high,
                'unread_count' => $request->user()->unreadNotifications()->count(),
            ]);
        }

        return Inertia::render('System/Notifications', ['alerts'=>$alerts,'high_count'=>$high]);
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
        $userIds = $company->users()->pluck('users.id');

        $activities = \Spatie\Activitylog\Models\Activity::query()
            ->where(function ($query) use ($userIds) {
                $query->whereIn('causer_id', $userIds)
                    ->orWhereNull('causer_id');
            })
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
        $userIds = $company->users()->pluck('users.id');
        $activities = \Spatie\Activitylog\Models\Activity::query()
            ->where(function ($query) use ($userIds): void {
                $query->whereIn('causer_id', $userIds)->orWhereNull('causer_id');
            })
            ->latest()
            ->limit(5000)
            ->get();

        return response()->streamDownload(function () use ($activities): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['date', 'acteur', 'evenement', 'objet', 'avant', 'apres'], ',', '"', '', "\r\n");
            foreach ($activities as $activity) {
                $properties = $activity->properties?->toArray() ?? [];
                fputcsv($output, [
                    $activity->created_at?->toIso8601String(),
                    $activity->causer?->name ?? 'Système',
                    $activity->description,
                    class_basename((string) $activity->subject_type),
                    json_encode($properties['old'] ?? [], JSON_UNESCAPED_UNICODE),
                    json_encode($properties['attributes'] ?? $properties, JSON_UNESCAPED_UNICODE),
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
        $q = $request->query('q'); $company = $this->company($request);
        if (strlen($q) < 2) return response()->json([]);
        $like = "%$q%"; $results = [];

        Employee::where('company_id',$company->id)->where(fn($w)=>$w->where('first_name','ilike',$like)->orWhere('last_name','ilike',$like)->orWhere('matricule','ilike',$like))->limit(5)->get()
            ->each(fn($e)=>$results[]=['group'=>'Employés','label'=>$e->matricule.' · '.$e->full_name,'link'=>route('hr.employees.show',$e->id)]);
        Client::where('company_id',$company->id)->where(fn($w)=>$w->where('name','ilike',$like)->orWhere('code','ilike',$like))->limit(5)->get()
            ->each(fn($c)=>$results[]=['group'=>'Clients','label'=>$c->code.' · '.$c->name,'link'=>route('sales.index',['tab'=>'clients'])]);
        Supplier::where('company_id',$company->id)->where(fn($w)=>$w->where('name','ilike',$like)->orWhere('code','ilike',$like))->limit(5)->get()
            ->each(fn($s)=>$results[]=['group'=>'Fournisseurs','label'=>$s->code.' · '.$s->name,'link'=>route('purchasing.index',['tab'=>'suppliers'])]);
        Account::where('company_id',$company->id)->where(fn($w)=>$w->where('number','ilike',$like)->orWhere('name','ilike',$like))->limit(5)->get()
            ->each(fn($a)=>$results[]=['group'=>'Comptes','label'=>$a->number.' · '.$a->name,'link'=>route('accounting.index',['tab'=>'accounts'])]);

        return response()->json($results);
    }

    /* ===== IMPORTS ===== */
    public function importIndex(Request $request)
    {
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
        $request->validate(['file'=>'required|file|mimes:csv,txt|max:5120']);
        $company = $this->company($request);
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
        $request->validate(['file'=>'required|file|mimes:csv,txt|max:5120']);
        $company = $this->company($request);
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
}
