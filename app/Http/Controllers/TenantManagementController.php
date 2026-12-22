<?php

namespace App\Http\Controllers;

use App\Models\Cabinet;
use App\Models\Company;
use App\Models\SystemModule;
use App\Models\User;
use App\Services\TenantAuditService;
use App\Services\TenantCompanyAccessService;
use App\Services\TenantProvisioningService;
use App\Services\UserProvisioningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TenantManagementController extends Controller
{
    public function __construct(
        private readonly TenantCompanyAccessService $access,
        private readonly TenantAuditService $audit,
        private readonly TenantProvisioningService $provisioning,
        private readonly UserProvisioningService $users,
    ) {}

    public function companies(Request $request): JsonResponse
    {
        return response()->json($this->access->accessibleCompanies($request->user())
            ->map(function (Company $company) use ($request): array {
                $context = $this->access->resolveAccess($request->user(), $company);

                return [
                    'id' => $company->id,
                    'name' => $company->name,
                    'role' => $context?->role ?? 'member',
                    'management_mode' => $company->management_mode,
                    'source' => $context?->source,
                ];
            }));
    }

    public function createCompany(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:companies,name'],
            'management_mode' => ['required', Rule::in(Company::MANAGEMENT_MODES)],
            'cabinet_id' => ['nullable', 'integer', 'exists:cabinets,id'],
            'permissions' => ['sometimes', 'array'],
            'permissions.modules' => ['sometimes', 'array'],
            'permissions.modules.*.can_view' => ['sometimes', 'boolean'],
            'permissions.modules.*.can_create' => ['sometimes', 'boolean'],
            'permissions.modules.*.can_edit' => ['sometimes', 'boolean'],
            'permissions.modules.*.can_delete' => ['sometimes', 'boolean'],
            'permissions.company.manage_company' => ['sometimes', 'boolean'],
            'permissions.company.manage_members' => ['sometimes', 'boolean'],
            'tax_regime' => ['nullable', Rule::in(Company::TAX_REGIMES)],
            'currency' => ['nullable', 'in:XOF,EUR,USD,GBP'],
            'timezone' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:2000'],
            'admin_name' => [Rule::requiredIf(($user->type ?? null) === 'CABINET'), 'nullable', 'string', 'max:255'],
            'admin_email' => [Rule::requiredIf(($user->type ?? null) === 'CABINET'), 'nullable', 'email', 'max:255', 'unique:users,email'],
            'admin_password' => [Rule::requiredIf(($user->type ?? null) === 'CABINET'), 'nullable', 'string', 'min:8', 'max:255', 'confirmed'],
        ]);

        $cabinet = null;
        if (! $user->isSuperAdmin()) {
            abort_unless(($user->type ?? 'COMPANY') === 'CABINET', 403);
            $cabinet = $this->manageableCabinet($user, $validated['cabinet_id'] ?? null);
            abort_if($validated['management_mode'] === 'SELF_MANAGED', 422, 'Un cabinet ne peut pas créer une société autonome sans mandat.');
        } elseif (! empty($validated['cabinet_id'])) {
            $cabinet = Cabinet::query()->whereKey($validated['cabinet_id'])->where('status', 'active')->firstOrFail();
        }

        if ($validated['management_mode'] === 'HYBRID' && empty($validated['permissions'])) {
            abort(422, 'Le mode hybride exige des permissions explicites.');
        }

        if ($validated['management_mode'] === 'CABINET_MANAGED' && $cabinet && empty($validated['permissions'])) {
            $validated['permissions'] = $this->fullPermissions();
        }
        if ($validated['management_mode'] === 'SELF_MANAGED' && $cabinet && empty($validated['permissions'])) {
            abort(422, 'Un rattachement à une société autonome exige des permissions explicites.');
        }

        if ($validated['management_mode'] !== 'SELF_MANAGED' && ! $cabinet) {
            abort(422, 'Un cabinet doit être associé à ce mode de gestion.');
        }

        [$company, $admin] = DB::transaction(function () use ($validated, $cabinet, $user): array {
            $company = $this->provisioning->createCompany([
                'name' => $validated['name'],
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'address' => $validated['address'] ?? null,
                'tax_regime' => $validated['tax_regime'] ?? 'reel_simplifie',
                'currency' => $validated['currency'] ?? 'XOF',
                'timezone' => $validated['timezone'] ?? 'Africa/Abidjan',
            ], $user->id);

            $company->update([
                'cabinet_id' => $cabinet?->id,
                'management_mode' => $validated['management_mode'],
            ]);

            if ($cabinet) {
                DB::table('cabinet_company_access')->updateOrInsert(
                    ['cabinet_id' => $cabinet->id, 'company_id' => $company->id],
                    [
                        'access_level' => $validated['management_mode'] === 'HYBRID' ? 'explicit' : 'full',
                        'permissions' => json_encode($validated['permissions'] ?? []),
                        'mandate' => true,
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                );
            }

            $admin = null;
            if (! empty($validated['admin_email'])) {
                $moduleIds = SystemModule::query()->where('is_active', true)->pluck('id')->all();
                $admin = $this->users->provisionUser([
                    'name' => $validated['admin_name'],
                    'email' => $validated['admin_email'],
                    'company_id' => $company->id,
                    'role' => 'admin-company',
                    'password' => $validated['admin_password'],
                    'modules' => $moduleIds,
                    'module_permissions' => array_map(fn (int $moduleId): array => [
                        'module_id' => $moduleId,
                        'can_view' => true,
                        'can_create' => true,
                        'can_edit' => true,
                        'can_delete' => true,
                    ], $moduleIds),
                ], $user)['user'];
            }

            return [$company->fresh(), $admin];
        });

        $this->audit->record($user, $company, 'company.created', 'company', 'success', [
            'management_mode' => $company->management_mode,
            'cabinet_id' => $company->cabinet_id,
        ]);

        if ($request->header('X-Inertia')) {
            $response = redirect()
                ->route('cabinet.dashboard')
                ->with('success', "Société '{$company->name}' créée avec son administrateur principal.");

            if ($admin) {
                $response->with('access_message', $this->users->buildAccessMessage(
                    $admin,
                    $validated['admin_password'],
                    $company->name,
                ));
            }

            return $response;
        }

        return response()->json([
            'id' => $company->id,
            'name' => $company->name,
            'admin_id' => $admin?->id,
        ], 201);
    }

    public function addCompanyMember(Request $request, Company $company): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['nullable', 'required_without:email', 'integer', 'exists:users,id'],
            'email' => ['nullable', 'required_without:user_id', 'email', 'max:255'],
            'role' => ['required', Rule::in(['admin', 'admin-company', 'manager', 'accountant', 'hr-manager', 'employee'])],
            'permissions' => ['required', 'array'],
            'permissions.modules' => ['required', 'array', 'min:1'],
            'permissions.modules.*' => ['required', 'array'],
            'permissions.modules.*.can_view' => ['sometimes', 'boolean'],
            'permissions.modules.*.can_create' => ['sometimes', 'boolean'],
            'permissions.modules.*.can_edit' => ['sometimes', 'boolean'],
            'permissions.modules.*.can_delete' => ['sometimes', 'boolean'],
            'permissions.company.manage_company' => ['sometimes', 'boolean'],
            'permissions.company.manage_members' => ['sometimes', 'boolean'],
        ]);
        $actor = $request->user();
        $context = $this->access->resolveAccess($actor, $company);
        abort_unless($actor->isSuperAdmin() || $context, 403);
        abort_unless($actor->isSuperAdmin()
            || ($context->source === 'company_membership' && in_array($context->role, ['admin', 'admin-company'], true))
            || ($context->source === 'cabinet_mandate' && $context->allows('company.manage_members')), 403);

        abort_if(
            ! $actor->isSuperAdmin()
                && $context->source === 'company_membership'
                && in_array($data['role'], ['admin', 'admin-company'], true),
            403,
            'Seul le super-administrateur ou un cabinet mandaté peut attribuer le rôle administrateur.',
        );

        $moduleCodes = array_keys($data['permissions']['modules']);
        $activeModuleCount = SystemModule::query()
            ->where('is_active', true)
            ->whereIn('code', $moduleCodes)
            ->count();
        abort_unless($activeModuleCount === count($moduleCodes), 422, 'Un ou plusieurs modules sont invalides ou inactifs.');

        $member = isset($data['email'])
            ? User::query()->where('email', strtolower(trim($data['email'])))->first()
            : User::query()->findOrFail($data['user_id']);
        if (! $member || ! $member->is_active) {
            throw ValidationException::withMessages([
                'email' => 'Aucun compte Fiducia actif ne correspond à cette adresse.',
            ]);
        }
        abort_unless(($member->type ?? 'COMPANY') === 'COMPANY', 422, 'Seuls les utilisateurs de type entreprise peuvent être affiliés à une société.');

        DB::table('company_user')->updateOrInsert(
            ['company_id' => $company->id, 'user_id' => $member->id],
            [
                'role' => $data['role'],
                'permissions' => json_encode($data['permissions']),
                'is_active' => true,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        $this->audit->record($actor, $company, 'company.member_added', 'user:'.$member->id, 'success', [
            'role' => $data['role'],
        ]);

        return $request->expectsJson()
            ? response()->json(['status' => 'active'], 201)
            : back()->with('success', "{$member->name} a été associé à {$company->name}. Son mot de passe reste inchangé.");
    }

    public function removeCompanyMember(Request $request, Company $company, User $member): JsonResponse
    {
        $actor = $request->user();
        $context = $this->access->resolveAccess($actor, $company);
        abort_unless($actor->isSuperAdmin() || $context, 403);
        abort_unless($actor->isSuperAdmin()
            || ($context->source === 'company_membership' && in_array($context->role, ['admin', 'admin-company'], true))
            || ($context->source === 'cabinet_mandate' && $context->allows('company.manage_members')), 403);

        $updated = DB::table('company_user')
            ->where('company_id', $company->id)
            ->where('user_id', $member->id)
            ->update(['is_active' => false, 'updated_at' => now()]);

        abort_unless($updated > 0, 404);
        $this->audit->record($actor, $company, 'company.member_revoked', 'user:'.$member->id, 'success');

        return response()->json(['status' => 'revoked']);
    }

    public function linkCabinet(Request $request, Company $company): JsonResponse
    {
        $validated = Validator::make($request->all(), [
            'cabinet_id' => ['sometimes', 'integer', 'exists:cabinets,id'],
            'access_level' => ['required', Rule::in(['read', 'accounting', 'full', 'explicit'])],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.modules' => ['sometimes', 'array'],
            'permissions.modules.*.can_view' => ['sometimes', 'boolean'],
            'permissions.modules.*.can_create' => ['sometimes', 'boolean'],
            'permissions.modules.*.can_edit' => ['sometimes', 'boolean'],
            'permissions.modules.*.can_delete' => ['sometimes', 'boolean'],
            'permissions.company.manage_company' => ['sometimes', 'boolean'],
            'permissions.company.manage_members' => ['sometimes', 'boolean'],
            'mandate_confirmed' => ['sometimes', 'accepted'],
        ])->validate();

        $actor = $request->user();
        $cabinet = $actor->isSuperAdmin()
            ? Cabinet::query()->whereKey($validated['cabinet_id'] ?? null)->where('status', 'active')->firstOrFail()
            : $this->manageableCabinet($actor, $validated['cabinet_id'] ?? null);

        if ($company->management_mode === 'SELF_MANAGED' && ! $actor->isSuperAdmin()) {
            abort_unless(! empty($validated['mandate_confirmed']), 422, 'La société autonome exige la confirmation explicite du mandat.');
        }
        abort_if($company->management_mode === 'HYBRID' && empty($validated['permissions']), 422, 'Le mode hybride exige des permissions explicites.');
        abort_if(
            $company->cabinet_id && $company->cabinet_id !== $cabinet->id && ! $actor->isSuperAdmin(),
            409,
            'La société est déjà rattachée à un autre cabinet.',
        );

        DB::transaction(function () use ($company, $cabinet, $validated): void {
            $company->update(['cabinet_id' => $cabinet->id]);
            DB::table('cabinet_company_access')->updateOrInsert(
                ['cabinet_id' => $cabinet->id, 'company_id' => $company->id],
                [
                    'access_level' => $validated['access_level'],
                    'permissions' => json_encode($validated['permissions']),
                    'mandate' => true,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        });

        $this->audit->record($actor, $company, 'company.cabinet_linked', 'cabinet:'.$cabinet->id, 'success', [
            'access_level' => $validated['access_level'],
        ]);

        return response()->json(['status' => 'linked']);
    }

    public function unlinkCabinet(Request $request, Company $company): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin()
            || (($actor->type ?? null) === 'CABINET'
                && DB::table('cabinet_memberships')
                    ->where('cabinet_id', $company->cabinet_id)
                    ->where('user_id', $actor->id)
                    ->where('role', 'owner')
                    ->where('is_active', true)
                    ->exists()), 403);

        $updated = DB::table('cabinet_company_access')
            ->where('company_id', $company->id)
            ->where('cabinet_id', $company->cabinet_id)
            ->update(['is_active' => false, 'updated_at' => now()]);
        abort_unless($updated > 0, 404);

        $this->audit->record($actor, $company, 'company.cabinet_unlinked', 'cabinet:'.$company->cabinet_id, 'success');

        return response()->json(['status' => 'revoked']);
    }

    public function createCabinet(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:cabinets,name'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'admin_password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ]);
        [$cabinet, $owner] = DB::transaction(function () use ($data): array {
            $cabinet = $this->access->createCabinet($data['name']);
            $owner = User::create([
                'name' => $data['admin_name'],
                'email' => strtolower($data['admin_email']),
                'password' => $data['admin_password'],
                'email_verified_at' => now(),
                'first_login_otp_required' => false,
                'first_login_otp_verified_at' => now(),
                'must_change_password' => false,
                'is_active' => true,
                'type' => 'CABINET',
            ]);
            DB::table('cabinet_memberships')->insert([
                'cabinet_id' => $cabinet->id,
                'user_id' => $owner->id,
                'role' => 'owner',
                'permissions' => null,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [$cabinet, $owner];
        });
        $this->audit->record($request->user(), $cabinet->company, 'cabinet.created', 'cabinet:'.$cabinet->id, 'success', [
            'owner_id' => $owner->id,
            'company_id' => $cabinet->company_id,
        ]);

        if ($request->header('X-Inertia')) {
            return redirect()
                ->route('super-admin.cabinets.index')
                ->with('success', 'Cabinet et espace comptable créés.')
                ->with('access_message', implode("\n", [
                    'Accès Fiducia - Cabinet',
                    "Cabinet : {$cabinet->name}",
                    "Utilisateur : {$owner->email}",
                    "Mot de passe : {$data['admin_password']}",
                    'Connexion : '.route('login'),
                ]));
        }

        return response()->json([
            'id' => $cabinet->id,
            'name' => $cabinet->name,
            'owner_id' => $owner->id,
            'company_id' => $cabinet->company_id,
        ], 201);
    }

    public function cabinetsIndex()
    {
        return Inertia::render('SuperAdmin/Cabinets/Index', [
            'cabinets' => Cabinet::query()
                ->with('company:id,name')
                ->with(['users' => fn ($query) => $query->wherePivot('is_active', true)->select('users.id', 'users.name', 'users.email')])
                ->withCount(['companies' => fn ($query) => $query
                    ->where('companies.is_active', true)
                    ->whereColumn('companies.id', '!=', 'cabinets.company_id')])
                ->where('status', 'active')
                ->orderBy('name')
                ->get(),
            'users' => User::query()
                ->whereNotExists(fn ($query) => $query->selectRaw('1')
                    ->from('company_user')
                    ->whereColumn('company_user.user_id', 'users.id')
                    ->where('company_user.is_active', true))
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'type']),
        ]);
    }

    public function initializeCabinetWorkspace(Request $request, Cabinet $cabinet)
    {
        abort_unless($cabinet->status === 'active', 409, 'Seul un cabinet actif peut recevoir un espace comptable.');
        $company = $this->access->ensureCabinetCompany($cabinet, $request->user()->id);
        $this->audit->record($request->user(), $company, 'cabinet.workspace_initialized', 'cabinet:'.$cabinet->id, 'success');

        return redirect()->route('super-admin.cabinets.index')->with('success', 'Espace comptable initialisé pour le cabinet.');
    }

    public function addCabinetMember(Request $request, Cabinet $cabinet)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role' => ['required', Rule::in(['owner', 'admin', 'member'])],
            'permissions' => ['sometimes', 'array'],
            'permissions.company.manage_company' => ['sometimes', 'boolean'],
            'permissions.company.manage_members' => ['sometimes', 'boolean'],
            'permissions.modules' => ['sometimes', 'array'],
            'permissions.modules.*.can_view' => ['sometimes', 'boolean'],
            'permissions.modules.*.can_create' => ['sometimes', 'boolean'],
            'permissions.modules.*.can_edit' => ['sometimes', 'boolean'],
            'permissions.modules.*.can_delete' => ['sometimes', 'boolean'],
        ]);
        $member = User::query()->findOrFail($data['user_id']);
        abort_if(
            DB::table('company_user')->where('user_id', $member->id)->where('is_active', true)->exists(),
            409,
            'Révoquez les affiliations entreprise avant de convertir ce compte en utilisateur cabinet.',
        );

        DB::transaction(function () use ($cabinet, $member, $data): void {
            $member->forceFill(['type' => 'CABINET'])->save();
            DB::table('cabinet_memberships')->updateOrInsert(
                ['cabinet_id' => $cabinet->id, 'user_id' => $member->id],
                [
                    'role' => $data['role'],
                    'permissions' => isset($data['permissions']) ? json_encode($data['permissions']) : null,
                    'is_active' => true,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        });
        $this->audit->record($request->user(), null, 'cabinet.member_added', 'user:'.$member->id, 'success', [
            'cabinet_id' => $cabinet->id,
            'role' => $data['role'],
        ]);

        if ($request->header('X-Inertia')) {
            return redirect()->route('super-admin.cabinets.index')->with('success', 'Utilisateur ajouté au cabinet.');
        }

        return response()->json(['status' => 'active'], 201);
    }

    public function removeCabinetMember(Request $request, Cabinet $cabinet, User $member)
    {
        $updated = DB::table('cabinet_memberships')
            ->where('cabinet_id', $cabinet->id)
            ->where('user_id', $member->id)
            ->update(['is_active' => false, 'updated_at' => now()]);
        abort_unless($updated > 0, 404);

        if (! DB::table('cabinet_memberships')->where('user_id', $member->id)->where('is_active', true)->exists()) {
            $member->forceFill(['type' => 'COMPANY'])->save();
        }

        $this->audit->record($request->user(), null, 'cabinet.member_revoked', 'user:'.$member->id, 'success', [
            'cabinet_id' => $cabinet->id,
        ]);

        if ($request->header('X-Inertia')) {
            return redirect()->route('super-admin.cabinets.index')->with('success', 'Accès cabinet révoqué.');
        }

        return response()->json(['status' => 'revoked']);
    }

    public function switchCompany(Request $request)
    {
        $data = $request->validate(['company_id' => ['required', 'integer']]);
        $context = $this->access->resolveAccess($request->user(), $data['company_id']);

        if (! $context) {
            abort(403, 'Accès non autorisé à cette société.');
        }

        $request->session()->put('active_company_id', $context->company->id);
        $this->audit->record($request->user(), $context->company, 'company.switched', 'company', 'success');

        if ($request->header('X-Inertia')) {
            return redirect()->route('dashboard')->with('success', 'Entreprise active : '.$context->company->name);
        }

        return response()->json([
            'id' => $context->company->id,
            'name' => $context->company->name,
        ]);
    }

    private function manageableCabinet(User $user, ?int $cabinetId): Cabinet
    {
        abort_unless(($user->type ?? null) === 'CABINET', 403);

        $query = $user->cabinets()
            ->wherePivot('is_active', true)
            ->where('cabinets.status', 'active')
            ->wherePivotIn('role', ['owner', 'admin']);

        if ($cabinetId) {
            $query->where('cabinets.id', $cabinetId);
        }

        return $query->firstOrFail();
    }

    private function fullPermissions(): array
    {
        $modules = SystemModule::query()->where('is_active', true)->pluck('code')->all();
        $permissions = ['company' => ['manage_company' => true, 'manage_members' => true]];
        foreach ($modules as $module) {
            $permissions['modules'][$module] = [
                'can_view' => true,
                'can_create' => true,
                'can_edit' => true,
                'can_delete' => true,
            ];
        }

        return $permissions;
    }
}
