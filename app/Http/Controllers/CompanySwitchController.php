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
        return Inertia::render('Companies/Select', [
            'companies' => $this->access->accessibleCompanies($request->user())
                ->map(fn (Company $company): array => ['id' => $company->id, 'name' => $company->name])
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
