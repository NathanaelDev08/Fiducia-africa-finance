<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\SystemModule;
use App\Models\User;
use App\Services\UserProvisioningService;
use App\Services\TenantCompanyAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class UserManagementController extends Controller
{
    public const ROLES = [
        'admin-company' => 'Administrateur d’entreprise',
        'accountant' => 'Comptable',
        'hr-manager' => 'Responsable RH',
        'payroll-manager' => 'Gestionnaire de Paie',
        'payroll-approver' => 'Validateur de paie',
        'tax-manager' => 'Fiscaliste',
        'commercial' => 'Commercial',
        'auditor' => 'Auditeur',
        'manager' => 'Manager',
        'employee' => 'Employé',
    ];

    private const COMPANY_ROLES = [
        'accountant',
        'hr-manager',
        'payroll-manager',
        'payroll-approver',
        'tax-manager',
        'commercial',
        'auditor',
        'manager',
        'employee',
    ];

    public function __construct(private UserProvisioningService $service) {}

    public function index()
    {
        return Inertia::render('SuperAdmin/Users/Index', [
            'users' => User::query()
                ->select('users.*', 'users.is_active as account_is_active')
                ->with(['companies', 'modules'])
                ->latest()
                ->get(),
            'companies' => Company::where('is_active', true)->get(['id', 'name']),
            'modules' => SystemModule::where('is_active', true)->orderBy('display_order')->get(),
            'roles' => self::ROLES,
        ]);
    }

    public function create(Request $request)
    {
        return Inertia::render('SuperAdmin/Users/Create', [
            'companies' => Company::where('is_active', true)->get(['id', 'name']),
            'modules' => SystemModule::where('is_active', true)->orderBy('display_order')->get(),
            'roles' => self::ROLES,
            'initialCompanyId' => $request->integer('company_id') ?: null,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->userRules(true));
        $result = $this->service->createUser($validated, $request->user());

        if ($result['access_message'] ?? null) {
            return back()
                ->with('success', "Utilisateur créé. {$result['user']->name} peut se connecter avec les identifiants indiqués.")
                ->with('access_message', $result['access_message']);
        }

        $flash = [
            $result['email_sent'] ? 'success' : 'error' => $result['email_sent']
                ? "Utilisateur créé. L’invitation a été envoyée à {$result['user']->email}. Vous pouvez aussi copier et transmettre le lien ci-dessous."
                : "Utilisateur créé, mais l’e-mail d’activation n’a pas été envoyé. Copiez et transmettez le lien ci-dessous.",
            'activation_url' => $result['activation_url'],
            'created_user' => $this->createdUserDetails($result),
        ];

        return back()->with($flash);
    }

    public function storeForCompany(Request $request)
    {
        $company = $this->activeCompany($request);
        $this->authorizeCompanyAdmin($request->user(), $company);
        $validated = $request->validate($this->userRules(false));
        $validated['company_id'] = $company->id;

        $result = $this->service->createUser($validated, $request->user());

        $flash = [
            $result['email_sent'] ? 'success' : 'error' => $result['email_sent']
                ? "Utilisateur créé. L’invitation a été envoyée à {$result['user']->email}. Vous pouvez aussi copier et transmettre le lien ci-dessous."
                : "Utilisateur créé, mais l’e-mail d’activation n’a pas été envoyé. Copiez et transmettez le lien ci-dessous.",
            'activation_url' => $result['activation_url'],
            'created_user' => $this->createdUserDetails($result),
        ];

        return back()->with($flash);
    }

    public function updateForCompany(Request $request, User $user)
    {
        $company = $this->activeCompany($request);
        $this->authorizeCompanyAdmin($request->user(), $company);
        $this->assertCompanyMember($user, $company);
        abort_if(
            $user->companies()->where('companies.id', '!=', $company->id)->exists(),
            409,
            'Les permissions de ce compte sont partagées avec une autre entreprise et ne peuvent pas être modifiées ici.',
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', 'string', Rule::in(self::COMPANY_ROLES)],
            'modules' => ['required', 'array', 'min:1'],
            'modules.*' => ['required', 'integer', 'distinct', 'exists:system_modules,id'],
            'module_permissions' => ['sometimes', 'array'],
            'module_permissions.*.module_id' => ['required_with:module_permissions', 'integer', 'distinct', 'exists:system_modules,id'],
            'module_permissions.*.can_view' => ['sometimes', 'boolean'],
            'module_permissions.*.can_create' => ['sometimes', 'boolean'],
            'module_permissions.*.can_edit' => ['sometimes', 'boolean'],
            'module_permissions.*.can_delete' => ['sometimes', 'boolean'],
        ]);

        $this->service->updateUserForCompany($user, $company, $validated);

        return back()->with('success', 'Utilisateur et accès mis à jour.');
    }

    public function resendActivation(User $user)
    {
        abort_if($user->email_verified_at, 409, 'Ce compte est déjà activé.');

        $result = $this->service->resendInvitation($user, request()->user()->name);
        $flash = [
            $result['email_sent'] ? 'success' : 'error' => $result['email_sent']
                ? "Invitation renvoyée à {$user->email}."
                : 'L’invitation n’a pas pu être envoyée. Copiez et transmettez le lien de secours ci-dessous.',
        ];
        if (! $result['email_sent']) {
            $flash['activation_url'] = $result['activation_url'];
        }

        return back()->with($flash);
    }

    public function resendActivationForCompany(Request $request, User $user)
    {
        $company = $this->activeCompany($request);
        $this->authorizeCompanyAdmin($request->user(), $company);
        $this->assertCompanyMember($user, $company);
        abort_if($user->email_verified_at, 409, 'Ce compte est déjà activé.');

        $result = $this->service->resendInvitation($user, $request->user()->name);
        $flash = [
            $result['email_sent'] ? 'success' : 'error' => $result['email_sent']
                ? "Invitation renvoyée à {$user->email}."
                : 'L’invitation n’a pas pu être envoyée. Copiez et transmettez le lien de secours ci-dessous.',
        ];
        if (! $result['email_sent']) {
            $flash['activation_url'] = $result['activation_url'];
        }

        return back()->with($flash);
    }

    public function resetPassword(User $user)
    {
        return $this->sendPasswordReset($user);
    }

    public function resetPasswordForCompany(Request $request, User $user)
    {
        $company = $this->activeCompany($request);
        $this->authorizeCompanyAdmin($request->user(), $company);
        $this->assertCompanyMember($user, $company);

        return $this->sendPasswordReset($user);
    }

    public function toggle(User $user)
    {
        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('success', 'Statut du compte mis à jour.');
    }

    public function toggleForCompany(Request $request, User $user)
    {
        $company = $this->activeCompany($request);
        $this->authorizeCompanyAdmin($request->user(), $company);
        $this->assertCompanyMember($user, $company);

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

    private function userRules(bool $includeCompany): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'company_id' => $includeCompany ? ['required', 'exists:companies,id'] : ['prohibited'],
            'role' => ['required', 'string', Rule::in($includeCompany ? array_keys(self::ROLES) : self::COMPANY_ROLES)],
            'modules' => ['required', 'array', 'min:1'],
            'modules.*' => ['required', 'integer', 'distinct', 'exists:system_modules,id'],
            'module_permissions' => ['sometimes', 'array'],
            'module_permissions.*.module_id' => ['required_with:module_permissions', 'integer', 'distinct', 'exists:system_modules,id'],
            'module_permissions.*.can_view' => ['sometimes', 'boolean'],
            'module_permissions.*.can_create' => ['sometimes', 'boolean'],
            'module_permissions.*.can_edit' => ['sometimes', 'boolean'],
            'module_permissions.*.can_delete' => ['sometimes', 'boolean'],
        ];

        if ($includeCompany) {
            $rules['password'] = ['nullable', 'string', 'min:8', 'max:255', 'confirmed'];
        }

        return $rules;
    }

    private function createdUserDetails(array $result): array
    {
        $user = $result['user']->load(['companies:id,name', 'modules:id,name']);
        $role = $user->getRoleNames()->first();

        return [
            'name' => $user->name,
            'email' => $user->email,
            'company' => $user->companies->first()?->name,
            'role' => self::ROLES[$role] ?? $role ?? '—',
            'modules' => $user->modules->pluck('name')->values()->all(),
            'email_sent' => $result['email_sent'],
            'activation_url' => $result['activation_url'],
        ];
    }

    private function activeCompany(Request $request): Company
    {
        $company = $request->attributes->get('company');
        abort_unless($company instanceof Company, 409, 'Aucune entreprise active n’est sélectionnée.');

        return $company;
    }

    private function authorizeCompanyAdmin(User $actor, Company $company): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        if (($actor->type ?? null) === 'CABINET') {
            $context = app(TenantCompanyAccessService::class)->resolveAccess($actor, $company);
            abort_unless(
                $context?->source === 'cabinet_mandate' && $context->allows('company.manage_members'),
                403,
                'Le mandat du cabinet ne permet pas de gérer les utilisateurs de cette société.',
            );

            return;
        }

        $isAdmin = $actor->companies()
            ->where('companies.id', $company->id)
            ->wherePivot('is_active', true)
            ->wherePivotIn('role', ['admin', 'admin-company'])
            ->exists();

        abort_unless($isAdmin, 403, 'Action réservée à l’administrateur de cette entreprise.');
    }

    private function assertCompanyMember(User $user, Company $company): void
    {
        abort_unless(
            $user->companies()->where('companies.id', $company->id)->exists(),
            404,
        );
    }

    private function sendPasswordReset(User $user)
    {
        $status = Password::sendResetLink(['email' => $user->email]);

        return back()->with(
            $status === Password::RESET_LINK_SENT ? 'success' : 'error',
            $status === Password::RESET_LINK_SENT
                ? "Un lien de réinitialisation a été envoyé à {$user->email}."
                : 'Le lien de réinitialisation n’a pas pu être envoyé. Vérifiez la configuration e-mail.',
        );
    }
}
