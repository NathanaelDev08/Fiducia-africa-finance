<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Cabinet;
use App\Models\Plan;
use App\Models\SystemModule;
use App\Models\Subscription;
use App\Modules\Tax\Services\CompanyTaxProfileService;
use App\Modules\Tax\Services\TaxRegimeService;
use App\Services\TenantProvisioningService;
use App\Services\CompanyUsageService;
use App\Services\TenantAuditService;
use App\Services\TenantCompanyAccessService;
use App\Services\UserProvisioningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CompanyController extends Controller
{
    public function __construct(
        private TenantProvisioningService $provisioning,
        private UserProvisioningService $users,
        private CompanyUsageService $usage,
        private TenantCompanyAccessService $tenantAccess,
        private TenantAuditService $audit,
    ) {
        $this->middleware('module:settings');
    }

    public function index(Request $request)
    {
        $companies = $this->usage->companies()
            ->when($request->search, fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower(trim((string) $request->search)) . '%']))
            ->latest()
            ->paginate(15);

        return Inertia::render('SuperAdmin/Companies/Index', [
            'companies' => $companies,
            'metrics' => $this->usage->overview(),
            'filters' => $request->only('search'),
        ]);
    }

    public function create()
    {
        return Inertia::render('SuperAdmin/Companies/Create', [
            'taxRegimes' => app(TaxRegimeService::class)->catalog(),
            'cabinets' => Cabinet::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:companies,name',
            'short_name' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string',
            'rccm' => 'nullable|string|max:100',
            'tax_id' => 'nullable|string|max:100',
            'tax_regime' => ['required', Rule::in(Company::TAX_REGIMES)],
            'annual_turnover' => 'nullable|numeric|min:0|max:9999999999999999',
            'tax_activity' => 'nullable|in:commerce,other,telecommunications_tic',
            'has_approved_management_center' => 'nullable|boolean',
            'tax_service_center' => 'nullable|in:cdi,dme,dge',
            'currency' => 'required|in:XOF,EUR,USD,GBP',
            'timezone' => 'required|string',
            'admin_name' => 'required|string|max:255',
            'admin_email' => 'required|email|max:255|unique:users,email',
            'admin_password' => 'required|string|min:8|max:255|confirmed',
            'management_mode' => ['nullable', Rule::in(Company::MANAGEMENT_MODES)],
            'cabinet_id' => ['nullable', 'integer', Rule::exists('cabinets', 'id')->where('status', 'active')],
            'cabinet_access_level' => ['nullable', Rule::in(['read', 'accounting', 'full'])],
        ]);

        $managementMode = $validated['management_mode'] ?? 'SELF_MANAGED';
        $cabinetId = $validated['cabinet_id'] ?? null;
        if ($managementMode !== 'SELF_MANAGED' && ! $cabinetId) {
            return back()->withErrors(['cabinet_id' => 'Un cabinet doit être associé à ce mode de gestion.'])->withInput();
        }

        try {
            [$company, $provisionedAdmin] = DB::transaction(function () use ($validated, $request, $managementMode, $cabinetId) {
                $company = $this->provisioning->createCompany($validated, $request->user()?->id);
                $this->syncCabinetLink(
                    $company,
                    $cabinetId,
                    $managementMode,
                    $validated['cabinet_access_level'] ?? 'full',
                );
                $moduleIds = SystemModule::query()->where('is_active', true)->pluck('id')->all();
                $modulePermissions = array_map(fn ($moduleId) => [
                    'module_id' => $moduleId,
                    'can_view' => true,
                    'can_create' => true,
                    'can_edit' => true,
                    'can_delete' => true,
                ], $moduleIds);

                $admin = $this->users->provisionUser([
                    'name' => $validated['admin_name'],
                    'email' => $validated['admin_email'],
                    'company_id' => $company->id,
                    'role' => 'admin-company',
                    'password' => $validated['admin_password'],
                    'modules' => $moduleIds,
                    'module_permissions' => $modulePermissions,
                ], $request->user());

                return [$company, $admin];
            });

            return redirect()
                ->route('super-admin.companies.index')
                ->with('success', "Entreprise '{$company->name}' créée. L’administrateur {$provisionedAdmin['user']->email} peut se connecter avec les identifiants indiqués.")
                ->with('access_message', implode("\n", [
                    'Accès Fiducia',
                    "Entreprise : {$company->name}",
                    "Identifiant : {$provisionedAdmin['user']->email}",
                    "Mot de passe : {$validated['admin_password']}",
                    'Connexion : ' . route('login'),
                ]));
        } catch (\Throwable $exception) {
            Log::error('Échec du provisionnement d’une entreprise.', [
                'exception' => $exception->getMessage(),
            ]);

            return back()
                ->withInput()
                ->with('error', 'Impossible de créer l’entreprise et son premier administrateur. Vérifiez les données et réessayez.');
        }
    }

    public function show(Company $company)
    {
        $company->load([
            'users' => fn($q) => $q->withPivot(['role', 'is_active']),
            'cabinet',
            'cabinetAccess',
        ]);

        $stats = [
            'employees' => $company->employees()->count(),
            'payslips' => $company->payslips()->count(),
            'clients' => $company->clients()->count(),
            'invoices' => $company->salesInvoices()->count(),
        ];

        $subscription = $company->subscriptions()->with('plan')->latest('starts_at')->first();

        return Inertia::render('SuperAdmin/Companies/Show', [
            'company' => $company,
            'stats' => $stats,
            'subscription' => $subscription,
            'plans' => Plan::where('is_active', true)->orderBy('price')->get(),
        ]);
    }

    public function edit(Company $company)
    {
        $company->load('cabinetAccess');

        return Inertia::render('SuperAdmin/Companies/Edit', [
            'company' => $company,
            'taxRegimes' => app(TaxRegimeService::class)->catalog(),
            'cabinets' => Cabinet::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Company $company)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:companies,name,' . $company->id,
            'short_name' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string',
            'rccm' => 'nullable|string|max:100',
            'tax_id' => 'nullable|string|max:100',
            'tax_regime' => ['required', Rule::in(Company::TAX_REGIMES)],
            'annual_turnover' => 'nullable|numeric|min:0|max:9999999999999999',
            'tax_activity' => 'nullable|in:commerce,other,telecommunications_tic',
            'has_approved_management_center' => 'nullable|boolean',
            'tax_service_center' => 'nullable|in:cdi,dme,dge',
            'currency' => 'required|in:XOF,EUR,USD,GBP',
            'timezone' => 'required|string',
            'management_mode' => ['nullable', Rule::in(Company::MANAGEMENT_MODES)],
            'cabinet_id' => ['nullable', 'integer', Rule::exists('cabinets', 'id')->where('status', 'active')],
            'cabinet_access_level' => ['nullable', Rule::in(['read', 'accounting', 'full'])],
        ]);

        $managementMode = $validated['management_mode'] ?? ($company->management_mode ?: 'SELF_MANAGED');
        $cabinetId = array_key_exists('cabinet_id', $validated) ? $validated['cabinet_id'] : $company->cabinet_id;
        if ($managementMode !== 'SELF_MANAGED' && ! $cabinetId) {
            return back()->withErrors(['cabinet_id' => 'Un cabinet doit être associé à ce mode de gestion.'])->withInput();
        }

        $profileFields = ['tax_regime', 'annual_turnover', 'tax_activity', 'has_approved_management_center', 'tax_service_center'];
        DB::transaction(function () use ($company, $validated, $profileFields, $request, $managementMode, $cabinetId): void {
            $company->update(array_diff_key($validated, array_flip($profileFields)));
            $this->syncCabinetLink(
                $company,
                $cabinetId,
                $managementMode,
                $validated['cabinet_access_level'] ?? 'full',
            );
            app(CompanyTaxProfileService::class)->update(
                $company,
                array_intersect_key($validated, array_flip($profileFields)),
                $request->user()?->id
            );
        });

        return redirect()
            ->route('super-admin.companies.index')
            ->with('success', 'Entreprise mise à jour.');
    }

    public function toggleActive(Company $company)
    {
        // is_active pilote l'UI d'administration ; is_blocked est ce que
        // EnforceCompanyBlock vérifie pour déconnecter immédiatement les
        // utilisateurs de l'entreprise. Les deux doivent rester synchronisés,
        // sinon suspendre une entreprise ici ne l'empêche pas réellement
        // d'utiliser le système tant que ses utilisateurs restent connectés.
        $willBeActive = !$company->is_active;

        $company->update([
            'is_active' => $willBeActive,
            'suspended_at' => $willBeActive ? null : now(),
            'is_blocked' => !$willBeActive,
            'blocked_at' => $willBeActive ? null : now(),
        ]);

        return back()->with('success',
            $willBeActive
                ? "Entreprise '{$company->name}' réactivée."
                : "Entreprise '{$company->name}' suspendue."
        );
    }

    public function updateSubscription(Request $request, Company $company)
    {
        $validated = $request->validate([
            'plan_id' => 'required|exists:plans,id',
            'status' => 'required|in:trial,active,cancelled,expired',
            'starts_at' => 'required|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
        ]);

        // Une entreprise n'a qu'un abonnement courant : on ferme les précédents
        // encore actifs/en essai avant d'ouvrir le nouveau.
        $company->subscriptions()
            ->whereIn('status', ['active', 'trial'])
            ->update(['status' => 'cancelled', 'cancelled_at' => now()]);

        $company->subscriptions()->create($validated);

        return back()->with('success', 'Abonnement mis à jour pour ' . $company->name . '.');
    }

    public function destroy(Company $company)
    {
        try {
            $company->delete(); // Cascade grâce aux FK ON DELETE CASCADE
            return redirect()
                ->route('super-admin.companies.index')
                ->with('success', "Entreprise '{$company->name}' supprimée avec toutes ses données.");
        } catch (\Exception $e) {
            return back()->with('error', 'Impossible de supprimer : ' . $e->getMessage());
        }
    }

    private function syncCabinetLink(Company $company, ?int $cabinetId, string $managementMode, string $accessLevel): void
    {
        $previousCabinetId = $company->cabinet_id;
        $company->update([
            'cabinet_id' => $cabinetId,
            'management_mode' => $managementMode,
        ]);

        DB::table('cabinet_company_access')
            ->where('company_id', $company->id)
            ->update(['is_active' => false, 'updated_at' => now()]);

        if (! $cabinetId) {
            if ($previousCabinetId) {
                $this->audit->record(request()->user(), $company, 'company.cabinet_unlinked', 'cabinet:'.$previousCabinetId, 'success');
            }

            return;
        }

        DB::table('cabinet_company_access')->updateOrInsert(
            ['cabinet_id' => $cabinetId, 'company_id' => $company->id],
            [
                'access_level' => $accessLevel,
                'permissions' => json_encode($this->tenantAccess->permissionsForLevel($accessLevel)),
                'mandate' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
        $this->audit->record(request()->user(), $company, 'company.cabinet_linked', 'cabinet:'.$cabinetId, 'success', [
            'access_level' => $accessLevel,
            'management_mode' => $managementMode,
        ]);
    }
}
