<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\Request;
use App\Services\TenantAuditService;
use App\Services\TenantCompanyAccessService;
use Inertia\Inertia;

class CompanySwitchController extends Controller
{
    public function __construct(
        private readonly TenantCompanyAccessService $access,
        private readonly TenantAuditService $audit,
    ) {}

    /** Liste JSON des entreprises autorisées pour l'utilisateur connecté */
    public function index(Request $request)
    {
        return response()->json($this->access->accessibleCompanies($request->user())
            ->map(function (Company $company) use ($request): array {
                $context = $this->access->resolveAccess($request->user(), $company);

                return [
                    'id' => $company->id,
                    'name' => $company->name,
                    'role' => $context?->role ?? 'member',
                ];
            }));
    }

    public function choose(Request $request)
    {
        $user = $request->user();
        $activeCompanyId = session('active_company_id');
        $roleLabels = [
            'super-admin' => 'Super Admin',
            'admin-company' => 'Administrateur',
            'admin' => 'Administrateur',
            'accountant' => 'Comptable',
            'hr' => 'Ressources Humaines',
            'payroll' => 'Gestionnaire Paie',
            'employee' => 'Collaborateur',
            'reader' => 'Lecteur',
            'cabinet' => 'Cabinet mandaté',
        ];

        return Inertia::render('Companies/Select', [
            'activeCompanyId' => $activeCompanyId ? (int) $activeCompanyId : null,
            'user' => [
                'name' => $user->name,
                'email' => $user->email,
            ],
            'companies' => $this->access->accessibleCompanies($user)
                ->map(function (Company $company) use ($user, $activeCompanyId, $roleLabels): array {
                    $context = $this->access->resolveAccess($user, $company);
                    $role = $context?->role ?? 'member';

                    return [
                        'id' => $company->id,
                        'name' => $company->name,
                        'currency' => $company->currency ?? 'XOF',
                        'role' => $role,
                        'role_label' => $roleLabels[$role] ?? ucfirst($role),
                        'is_cabinet' => $context?->source === 'cabinet_mandate',
                        'is_active_session' => $activeCompanyId !== null && (int) $activeCompanyId === (int) $company->id,
                    ];
                })
                ->values()
                ->all(),
        ]);
    }

    /** Changement d'entreprise active — REFUSE si non autorisée */
    public function switch(Request $request, Company $company)
    {
        $context = $this->access->resolveAccess($request->user(), $company);
        if (! $context) {
            abort(403, 'Accès non autorisé à cette entreprise.');
        }

        session(['active_company_id' => $context->company->id]);
        $this->audit->record($request->user(), $context->company, 'company.switched', 'company', 'success');

        return back()->with('success', 'Entreprise active : '.$context->company->name);
    }
}
