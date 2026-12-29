<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CustomFieldDefinition;
use App\Models\Setting;
use App\Models\SupportAccessRequest;
use App\Modules\Tax\Services\CompanyTaxProfileService;
use App\Modules\Tax\Services\TaxRegimeService;
use App\Modules\Payroll\Services\PayrollRulesService;
use App\Services\TenantCompanyAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class SettingsController extends Controller
{
    public function index(Request $request)
    {
        $company = $this->currentCompany($request);

        if (!$company) {
            return redirect()->route('dashboard');
        }

        $tab = $request->get('tab', 'company');
        $tenantAccess = app(TenantCompanyAccessService::class)
            ->resolveAccess($request->user(), $company);
        $canManageUsers = $request->user()->isSuperAdmin()
            || ($tenantAccess?->source === 'cabinet_mandate' && $tenantAccess->allows('company.manage_members'))
            || DB::table('company_user')
                ->where('company_id', $company->id)
                ->where('user_id', $request->user()->id)
                ->where('is_active', true)
                ->whereIn('role', ['admin', 'admin-company'])
                ->exists();

        $menu = [
            ['key' => 'company', 'label' => 'Entreprise', 'description' => 'Informations générales'],
            ['key' => 'taxes', 'label' => 'Fiscalité', 'description' => 'Taxes et impôts'],
            ['key' => 'payroll', 'label' => 'Paie', 'description' => 'Cotisations et salaires'],
            ['key' => 'accounting', 'label' => 'Comptabilité', 'description' => 'Journaux et comptes'],
            ['key' => 'general', 'label' => 'Général', 'description' => 'Préférences système'],
        ];

        if ($canManageUsers && ! $request->user()->is_support_account) {
            $menu[] = ['key' => 'users', 'label' => 'Utilisateurs', 'description' => 'Comptes et accès'];
            $menu[] = ['key' => 'user-management', 'label' => 'Gestion utilisateurs', 'description' => 'Comptes et modules'];
            $menu[] = ['key' => 'custom-fields', 'label' => 'Champs personnalisés', 'description' => 'Personnaliser les fiches clients et fournisseurs'];
            $menu[] = ['key' => 'support', 'label' => 'Assistance à distance', 'description' => 'Demandes d’accès temporaires'];
        }

        if ($request->user()?->isSuperAdmin()) {
            $menu[] = [
                'key' => 'super-admin',
                'label' => 'Super Admin',
                'description' => 'Entreprises, abonnements et activation',
                'href' => route('super-admin.companies.index'),
            ];
        }

        $data = [
            'company' => $company,
            'tab' => $tab,
            'menu' => $menu,
        ];

        if ($tab === 'company') {
            $taxRegimeService = app(TaxRegimeService::class);
            $data['taxRegimes'] = $taxRegimeService->catalog();
            $data['regimeSuggestion'] = $company->currency === 'XOF'
                ? $taxRegimeService->suggestRegime($company->annual_turnover === null ? null : (float) $company->annual_turnover)
                : null;
            $data['taxRegimeHistory'] = $company->taxRegimeHistory()
                ->with('actor:id,name')
                ->limit(10)
                ->get();
        }

        if ($tab === 'users') {
            abort_unless($canManageUsers, 403, 'Action réservée à l’administrateur de cette entreprise.');

            $data['users'] = $company->users()
                ->withPivot(['role', 'is_active'])
                ->orderBy('name')
                ->get(['users.id', 'users.name', 'users.email', 'users.email_verified_at', 'users.last_seen_at', 'users.created_at']);
        }

        if ($tab === 'taxes') {
            $data['taxes'] = DB::table('taxes')
                ->where('company_id', $company->id)
                ->orderBy('name')
                ->get();
        }

        if ($tab === 'payroll') {
            $data['contributions'] = DB::table('social_contributions')
                ->where('is_active', true)
                ->orderBy('name')
                ->get();
            $data['pay_items'] = DB::table('pay_items')
                ->where('is_active', true)
                ->orderBy('display_order')
                ->get();
            $data['payrollRules'] = app(PayrollRulesService::class)->forCompany($company);
        }

        if ($tab === 'accounting') {
            $data['journals'] = DB::table('journals')
                ->where('company_id', $company->id)
                ->orderBy('code')
                ->get();
            $data['charts'] = DB::table('chart_accounts')
                ->where('company_id', $company->id)
                ->get();
            $data['fiscalYears'] = \App\Modules\Accounting\Models\FiscalYear::where('company_id', $company->id)
                ->withCount('periods')
                ->orderByDesc('start_date')
                ->get();
        }

        if ($tab === 'general') {
            $data['settings'] = Setting::where('company_id', $company->id)
                ->get()
                ->keyBy('key');

            $data['dashboardPreferences'] = ['home_view' => 'dashboard'];
            if (Schema::hasTable('dashboard_preferences')) {
                $storedPreferences = DB::table('dashboard_preferences')
                    ->where('user_id', $request->user()->id)
                    ->where('company_id', $company->id)
                    ->value('preferences');
                $preferences = is_string($storedPreferences)
                    ? json_decode($storedPreferences, true)
                    : $storedPreferences;
                if (is_array($preferences)) {
                    $data['dashboardPreferences'] = array_merge(
                        $data['dashboardPreferences'],
                        $preferences
                    );
                }
            }
        }

        if ($tab === 'user-management') {
            abort_unless($canManageUsers, 403, 'Action réservée à l’administrateur de cette entreprise.');

            $data['users'] = $company->users()
                ->with(['modules'])
                ->withPivot(['role', 'is_active', 'permissions'])
                ->orderBy('name')
                ->get([
                    'users.id',
                    'users.name',
                    'users.email',
                    'users.email_verified_at',
                    'users.is_active as account_is_active',
                    'users.last_seen_at',
                    'users.created_at',
                ]);
            $data['users']->each(function ($user): void {
                $permissions = $user->pivot->permissions;
                if (is_string($permissions)) {
                    $permissions = json_decode($permissions, true);
                }
                $user->pivot->setAttribute(
                    'permissions',
                    is_array($permissions) ? $permissions : [],
                );
            });
            $data['modules'] = \App\Models\SystemModule::where('is_active', true)->orderBy('display_order')->get();
        }

        if ($tab === 'custom-fields') {
            abort_unless($canManageUsers && ! $request->user()->is_support_account, 403, 'Action réservée à l’administrateur de cette entreprise.');
            $data['customFields'] = CustomFieldDefinition::where('company_id', $company->id)
                ->orderBy('entity_type')
                ->orderBy('id')
                ->get();
        }

        if ($tab === 'support') {
            abort_unless($canManageUsers && ! $request->user()->is_support_account, 403, 'Action réservée à l’administrateur du tenant.');

            $data['supportRequests'] = SupportAccessRequest::query()
                ->with([
                    'supportUser:id,name,email',
                    'approvedBy:id,name',
                    'audits' => fn ($query) => $query->with('actor:id,name')->latest()->limit(10),
                ])
                ->where('company_id', $company->id)
                ->latest('requested_at')
                ->limit(20)
                ->get();
        }

        return Inertia::render('Settings/Index', $data);
    }

    public function updateCompany(Request $request, Company $company)
    {
        $activeCompany = $request->attributes->get('company');
        abort_unless($activeCompany && $company->id === $activeCompany->id, 403);
        $this->ensureTenantAdmin($request, $company);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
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
        ]);

        $profileFields = ['tax_regime', 'annual_turnover', 'tax_activity', 'has_approved_management_center', 'tax_service_center'];
        $company->update(array_diff_key($validated, array_flip($profileFields)));
        app(CompanyTaxProfileService::class)->update(
            $company,
            array_intersect_key($validated, array_flip($profileFields)),
            $request->user()?->id
        );

        return back()->with('success', 'Informations entreprise mises à jour.');
    }

    public function updateSettings(Request $request, Company $company)
    {
        $activeCompany = $request->attributes->get('company');
        abort_unless($activeCompany && $company->id === $activeCompany->id, 403);
        $this->ensureTenantAdmin($request, $company);

        $validated = $request->validate([
            'language' => 'required|in:fr,en',
            'timezone' => 'required|string',
            'invoice_payment_days' => 'required|integer|min:0|max:90',
        ]);

        foreach ($validated as $key => $value) {
            Setting::updateOrCreate(
                ['company_id' => $company->id, 'key' => $key],
                ['value' => $value, 'group' => 'general']
            );
        }

        return back()->with('success', 'Paramètres enregistrés.');
    }

    public function updatePayrollRules(Request $request, Company $company, PayrollRulesService $payrollRules)
    {
        $activeCompany = $request->attributes->get('company');
        abort_unless($activeCompany && $company->id === $activeCompany->id, 403);
        $this->ensureTenantAdmin($request, $company);

        $validated = $request->validate([
            'payroll_rules' => 'required|array',
            'payroll_rules.monthly_work_hours' => 'required|numeric|min:1|max:744',
            'payroll_rules.work_days_per_month' => 'required|numeric|min:1|max:31',
            'payroll_rules.cnps.employee_retirement_rate' => 'required|numeric|min:0|max:100',
            'payroll_rules.cnps.employer_retirement_rate' => 'required|numeric|min:0|max:100',
            'payroll_rules.cnps.retirement_ceiling' => 'required|numeric|min:0',
            'payroll_rules.cnps.family_benefits_rate' => 'required|numeric|min:0|max:100',
            'payroll_rules.cnps.work_accident_rate' => 'required|numeric|min:0|max:100',
            'payroll_rules.cnps.family_and_accident_ceiling' => 'required|numeric|min:0',
            'payroll_rules.cmu.monthly_per_affiliated_employee' => 'required|numeric|min:0',
            'payroll_rules.cmu.employee_share_percent' => 'required|numeric|min:0|max:100',
            'payroll_rules.fdfp.apprenticeship_rate' => 'required|numeric|min:0|max:100',
            'payroll_rules.fdfp.continuing_training_rate' => 'required|numeric|min:0|max:100',
            'payroll_rules.its.brackets' => 'required|array|size:6',
            'payroll_rules.its.brackets.*.lower' => 'required|numeric|min:0',
            'payroll_rules.its.brackets.*.upper' => 'nullable|numeric|min:0',
            'payroll_rules.its.brackets.*.marginal_rate' => 'required|numeric|min:0|max:100',
            'payroll_rules.its.ricf_per_half_part' => 'required|numeric|min:0',
            'payroll_rules.its.maximum_tax_parts' => 'required|numeric|min:1|max:20',
            'payroll_rules.its.deduct_employee_cnps' => 'required|boolean',
            'payroll_rules.its.rounding_decimals' => 'required|integer|min:0|max:2',
            'payroll_rules.its.display_rate_percent' => 'nullable|numeric|min:0|max:100',
            'payroll_rules.employer_contribution.local_rate' => 'required|numeric|min:0|max:100',
            'payroll_rules.employer_contribution.expatriate_rate' => 'required|numeric|min:0|max:100',
            'payroll_rules.transport_tax_free_ceiling' => 'required|numeric|min:0',
            'payroll_rules.representation_is_taxable' => 'required|boolean',
            'payroll_rules.seniority.minimum_completed_years' => 'required|integer|min:0|max:60',
            'payroll_rules.seniority.rate_per_year' => 'required|numeric|min:0|max:100',
            'payroll_rules.seniority.maximum_rate' => 'required|numeric|min:0|max:100',
            'payroll_rules.overtime_rates' => 'required|array|size:4',
            'payroll_rules.overtime_rates.*' => 'required|numeric|min:0|max:500',
            'payroll_rules.accounting' => 'required|array',
            'payroll_rules.accounting.*' => ['required', 'string', 'regex:/^\d{3,20}$/'],
        ]);

        $rules = $payrollRules->saveForCompany($company, $validated['payroll_rules']);

        activity()
            ->performedOn($company)
            ->causedBy($request->user())
            ->withProperties(['source' => $rules['source'], 'provisional' => true])
            ->log('Paramètres de paie mis à jour');

        return back()->with('success', 'Paramètres de paie enregistrés. Ils restent provisoires jusqu’à validation par vos organismes.');
    }

    // ═══════════ CRUD FISCALITÉ ═══════════
    public function storeTax(Request $request)
    {
        $company = $this->currentCompany($request);
        $this->ensureTenantAdmin($request, $company);
        $v = $request->validate(['name'=>'required|string|max:100','code'=>'required|string|max:20','type'=>'required|in:vat,other']);
        DB::table('taxes')->insert(['company_id'=>$company->id,'name'=>$v['name'],'code'=>$v['code'],'type'=>$v['type'],'scope'=>'both','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success', 'Taxe ajoutée.');
    }

    public function updateTax(Request $request, $id)
    {
        $company = $this->currentCompany($request);
        $this->ensureTenantAdmin($request, $company);
        $v = $request->validate(['name'=>'required|string|max:100','code'=>'required|string|max:20','type'=>'required|in:vat,other']);
        DB::table('taxes')->where('id',$id)->where('company_id', $company->id)->update(['name'=>$v['name'],'code'=>$v['code'],'type'=>$v['type'],'updated_at'=>now()]);
        return back()->with('success', 'Taxe mise à jour.');
    }

    public function destroyTax(Request $request, $id)
    {
        $company = $this->currentCompany($request);
        $this->ensureTenantAdmin($request, $company);
        DB::table('taxes')->where('id',$id)->where('company_id', $company->id)->delete();
        return back()->with('success', 'Taxe supprimée.');
    }

    // ═══════════ CRUD PAIE ═══════════
    public function storeContribution(Request $request)
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Action réservée aux super-administrateurs.');
        $v = $request->validate(['name'=>'required|string|max:100','code'=>'required|string|max:20','organism'=>'nullable|string|max:100']);
        DB::table('social_contributions')->insert(['code'=>$v['code'],'name'=>$v['name'],'organism'=>$v['organism'] ?? 'CNPS','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success', 'Cotisation ajoutée.');
    }

    public function storePayItem(Request $request)
    {
        $company = $this->currentCompany($request);
        $this->ensureTenantAdmin($request, $company);
        $v = $request->validate(['name'=>'required|string|max:100','code'=>'required|string|max:20','type'=>'required|in:earning,deduction']);
        DB::table('pay_items')->insert(['company_id'=>$company->id,'code'=>$v['code'],'name'=>$v['name'],'type'=>$v['type'],'calculation_method'=>'fixed','base_type'=>'gross','is_taxable'=>false,'is_subject_to_contributions'=>false,'is_visible_on_payslip'=>true,'display_order'=>99,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success', 'Rubrique de paie ajoutée.');
    }

    // ═══════════ CRUD COMPTABILITÉ ═══════════
    public function storeJournal(Request $request)
    {
        $company = $this->currentCompany($request);
        $this->ensureTenantAdmin($request, $company);
        $v = $request->validate(['code'=>'required|string|max:10','name'=>'required|string|max:100','type'=>'required|string|max:20']);
        DB::table('journals')->insert(['company_id'=>$company->id,'code'=>$v['code'],'name'=>$v['name'],'type'=>$v['type'],'next_number'=>1,'is_active'=>true,'requires_attachment'=>false,'created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success', 'Journal ajouté.');
    }

    // ═══════════ STATUT UTILISATEUR ═══════════
    public function toggleUser(Request $request, \App\Models\User $user)
    {
        $company = $this->currentCompany($request);
        $actor = $request->user();

        $isAllowed = $actor->isSuperAdmin()
            || ($company && DB::table('company_user')
                ->where('company_id', $company->id)
                ->where('user_id', $actor->id)
                ->where('is_active', true)
                ->whereIn('role', ['admin', 'admin-company'])
                ->exists());

        abort_unless($isAllowed, 403, 'Action réservée aux administrateurs de l\'entreprise.');
        abort_unless($company && $user->companies()->where('companies.id', $company->id)->exists(), 404);

        $membership = DB::table('company_user')
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->first();
        abort_unless($membership, 404);
        $active = ! (bool) $membership->is_active;

        DB::table('company_user')
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->update(['is_active' => $active, 'updated_at' => now()]);

        return back()->with('success', $active ? 'Accès réactivé pour cette entreprise.' : 'Accès suspendu pour cette entreprise.');
    }
}
