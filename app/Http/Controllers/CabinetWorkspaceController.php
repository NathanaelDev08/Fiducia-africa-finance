<?php

namespace App\Http\Controllers;

use App\Models\Cabinet;
use App\Models\Company;
use App\Models\SystemModule;
use App\Models\User;
use App\Services\TenantAuditService;
use App\Services\TenantCompanyAccessService;
use App\Support\TenantAccessContext;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CabinetWorkspaceController extends Controller
{
    public function __construct(
        private readonly TenantCompanyAccessService $access,
        private readonly TenantAuditService $audit,
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $cabinets = $this->activeCabinets($user);
        $cabinetData = $cabinets->map(function (Cabinet $cabinet) use ($user): array {
            $ownCompany = $cabinet->company;
            $ownContext = $ownCompany ? $this->access->resolveCabinetAccess($user, $ownCompany) : null;
            $clients = collect();
            $archivedClients = collect();

            Company::query()
                ->where('cabinet_id', $cabinet->id)
                ->when($ownCompany, fn ($query) => $query->whereKeyNot($ownCompany->id))
                ->orderBy('name')
                ->get()
                ->each(function (Company $company) use ($user, &$clients, &$archivedClients): void {
                    $context = $this->access->resolveCabinetAccess($user, $company);
                    if (! $context) {
                        return;
                    }

                    $entry = $this->companySummary($company, $context);
                    if ($company->archived_at) {
                        $archivedClients->push($entry);
                    } else {
                        $clients->push($entry);
                    }
                });

            return [
                'id' => $cabinet->id,
                'name' => $cabinet->name,
                'role' => $cabinet->pivot->role,
                'can_create' => in_array($cabinet->pivot->role, ['owner', 'admin'], true),
                'own_company' => $ownCompany && $ownContext
                    ? [
                        'id' => $ownCompany->id,
                        'name' => $ownCompany->name,
                        'can_open' => $ownCompany->is_active && ! $ownCompany->archived_at,
                    ]
                    : null,
                'companies' => $clients->values()->all(),
                'archived_companies' => $archivedClients->values()->all(),
            ];
        });

        $this->audit->record($user, null, 'cabinet.workspace_viewed', 'cabinet', 'success', [
            'cabinet_ids' => $cabinets->pluck('id')->all(),
        ]);

        return Inertia::render('Cabinet/Dashboard', [
            'cabinets' => $cabinetData->values()->all(),
        ]);
    }

    public function create(Request $request)
    {
        $cabinets = $this->manageableCabinets($request->user());
        abort_if($cabinets->isEmpty(), 403, 'Vous ne pouvez pas créer de société pour ce cabinet.');

        return Inertia::render('Cabinet/Companies/Create', [
            'cabinets' => $cabinets->map(fn (Cabinet $cabinet): array => [
                'id' => $cabinet->id,
                'name' => $cabinet->name,
            ])->values()->all(),
            'modules' => SystemModule::query()
                ->where('is_active', true)
                ->orderBy('display_order')
                ->get(['code', 'name'])
                ->map(fn (SystemModule $module): array => ['code' => $module->code, 'name' => $module->name])
                ->all(),
        ]);
    }

    public function edit(Request $request, Company $company)
    {
        [$cabinet] = $this->authorizeCompanyManagement($request->user(), $company);
        abort_if($cabinet->company_id === $company->id, 403, 'La société comptable du cabinet se gère depuis son espace dédié.');

        return Inertia::render('Cabinet/Companies/Edit', [
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'email' => $company->email,
                'phone' => $company->phone,
                'address' => $company->address,
                'tax_regime' => $company->tax_regime,
                'currency' => $company->currency,
                'timezone' => $company->timezone,
                'archived' => (bool) $company->archived_at,
            ],
        ]);
    }

    public function update(Request $request, Company $company)
    {
        [$cabinet] = $this->authorizeCompanyManagement($request->user(), $company);
        abort_if($cabinet->company_id === $company->id, 403, 'La société comptable du cabinet se gère depuis son espace dédié.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('companies', 'name')->ignore($company->id)],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:2000'],
            'tax_regime' => ['required', Rule::in(Company::TAX_REGIMES)],
            'currency' => ['required', 'in:XOF,EUR,USD,GBP'],
            'timezone' => ['required', 'string', 'max:100'],
        ]);

        $company->update($data);
        $this->audit->record($request->user(), $company, 'company.updated', 'company', 'success', [
            'fields' => array_keys($data),
        ]);

        return back()->with('success', 'Les informations de la société ont été mises à jour.');
    }

    public function archive(Request $request, Company $company)
    {
        [$cabinet] = $this->authorizeCompanyManagement($request->user(), $company);
        abort_if($cabinet->company_id === $company->id, 403, 'La société comptable du cabinet ne peut pas être archivée ici.');
        abort_if($company->archived_at, 409, 'Cette société est déjà archivée.');

        $company->update(['archived_at' => now()]);
        if ((int) $request->session()->get('active_company_id') === $company->id) {
            $request->session()->forget('active_company_id');
        }
        $this->audit->record($request->user(), $company, 'company.archived', 'company', 'success');

        return back()->with('success', 'Société archivée. Ses données sont conservées et pourront être restaurées.');
    }

    public function restore(Request $request, Company $company)
    {
        [$cabinet] = $this->authorizeCompanyManagement($request->user(), $company);
        abort_if($cabinet->company_id === $company->id, 403, 'La société comptable du cabinet ne peut pas être restaurée ici.');
        abort_unless($company->archived_at, 409, 'Cette société n’est pas archivée.');

        $company->update(['archived_at' => null]);
        $this->audit->record($request->user(), $company, 'company.restored', 'company', 'success');

        return back()->with('success', 'Société restaurée.');
    }

    private function activeCabinets(User $user): Collection
    {
        return $user->cabinets()
            ->wherePivot('is_active', true)
            ->where('cabinets.status', 'active')
            ->with('company')
            ->orderBy('cabinets.name')
            ->get();
    }

    private function manageableCabinets(User $user): Collection
    {
        return $this->activeCabinets($user)
            ->filter(fn (Cabinet $cabinet): bool => in_array($cabinet->pivot->role, ['owner', 'admin'], true))
            ->values();
    }

    private function companySummary(Company $company, TenantAccessContext $context): array
    {
        return [
            'id' => $company->id,
            'name' => $company->name,
            'email' => $company->email,
            'management_mode' => $company->management_mode,
            'status' => $company->archived_at ? 'archived' : ($company->is_active ? 'active' : 'inactive'),
            'can_manage' => $context->allows('company.manage_company'),
            'can_manage_members' => $context->allows('company.manage_members'),
            'can_open' => $company->is_active && ! $company->archived_at,
        ];
    }

    private function authorizeCompanyManagement(User $user, Company $company): array
    {
        $cabinet = $user->cabinets()
            ->where('cabinets.id', $company->cabinet_id)
            ->wherePivot('is_active', true)
            ->where('cabinets.status', 'active')
            ->first();

        abort_unless($cabinet, 403, 'Cette société ne fait pas partie d’un cabinet auquel vous avez accès.');

        $context = $this->access->resolveCabinetAccess($user, $company);
        abort_unless($context?->allows('company.manage_company'), 403, 'Votre mandat ne permet pas de gérer cette société.');

        return [$cabinet, $context];
    }
}
