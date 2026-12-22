<?php
namespace App\Services;

use App\Models\Company;
use App\Models\SystemModule;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class UserProvisioningService
{
    private const ASSIGNABLE_ROLES = [
        'admin-company',
        'accountant',
        'hr-manager',
        'payroll-manager',
        'tax-manager',
        'commercial',
        'auditor',
        'manager',
        'employee',
    ];

    public function __construct(private UserActivationService $activation) {}

    public function createUser(array $data, User $invitedBy): array
    {
        $provisioned = DB::transaction(fn () => $this->provisionUser($data, $invitedBy));
        if (isset($data['password']) && is_string($data['password']) && $data['password'] !== '') {
            $company = $provisioned['user']->companies()->whereKey($data['company_id'])->first();

            return [
                'user' => $provisioned['user'],
                'email_sent' => true,
                'activation_url' => null,
                'access_message' => $this->buildAccessMessage(
                    $provisioned['user'],
                    $data['password'],
                    $company?->name,
                ),
            ];
        }

        $activationUrl = route('activation.show', [
            'user' => $provisioned['user']->id,
            'token' => $provisioned['activation_token'],
        ]);
        $emailSent = $this->sendInvitation($provisioned, $invitedBy->name);

        return [
            'user' => $provisioned['user'],
            'email_sent' => $emailSent,
            'activation_url' => $activationUrl,
        ];
    }

    public function provisionUser(array $data, User $invitedBy): array
    {
        $companyId = (int) ($data['company_id'] ?? 0);
        $requestedRole = (string) ($data['role'] ?? 'employee');
        $directPassword = array_key_exists('password', $data) && is_string($data['password']) && $data['password'] !== ''
            ? $data['password']
            : null;
        $company = Company::query()->whereKey($companyId)->where('is_active', true)->first();

        if (! $company) {
            throw new \RuntimeException('L’entreprise active est introuvable.');
        }

        if (! $invitedBy->isSuperAdmin() && ! $this->isCompanyAdminFor($invitedBy, $company)) {
            throw new \RuntimeException('Vous ne pouvez gérer les utilisateurs que de votre entreprise active.');
        }

        if (! in_array($requestedRole, self::ASSIGNABLE_ROLES, true)) {
            throw new \RuntimeException('Le rôle demandé ne peut pas être attribué.');
        }

        $cabinetCanManageMembers = ($invitedBy->type ?? null) === 'CABINET'
            && $this->isCompanyAdminFor($invitedBy, $company);
        if (! $invitedBy->isSuperAdmin() && $requestedRole === 'admin-company' && ! $cabinetCanManageMembers) {
            throw new \RuntimeException('Un administrateur d’entreprise ne peut pas créer un autre administrateur.');
        }

        $moduleSync = $this->buildModuleSync(
            $data['modules'] ?? [],
            $data['module_permissions'] ?? [],
        );

        $user = User::create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'password' => Hash::make($directPassword ?: Str::random(64)),
            'email_verified_at' => $directPassword === null ? null : now(),
            'must_change_password' => $directPassword === null,
            'is_active' => true,
            'first_login_otp_required' => $directPassword === null,
            'type' => 'COMPANY',
        ]);

        $pivotRole = $requestedRole === 'admin-company' ? 'admin' : $requestedRole;
        $user->companies()->attach($company->id, [
            'role' => $pivotRole,
            'is_active' => true,
            'permissions' => json_encode($this->companyPermissionsFromModuleSync($moduleSync)),
        ]);

        $role = Role::firstOrCreate(['name' => $requestedRole, 'guard_name' => 'web']);
        $user->syncRoles([$role]);
        $user->modules()->sync($moduleSync);

        return [
            'user' => $user,
            'activation_token' => $directPassword === null ? $this->activation->issue($user) : null,
        ];
    }

    public function updateUserForCompany(User $user, Company $company, array $data): void
    {
        $requestedRole = (string) ($data['role'] ?? '');
        if (! in_array($requestedRole, self::ASSIGNABLE_ROLES, true) || $requestedRole === 'admin-company') {
            throw new \RuntimeException('Le rôle demandé ne peut pas être attribué.');
        }

        if (! $user->companies()->where('companies.id', $company->id)->exists()) {
            throw new \RuntimeException('L’utilisateur n’appartient pas à cette entreprise.');
        }

        $moduleSync = $this->buildModuleSync(
            $data['modules'] ?? [],
            $data['module_permissions'] ?? [],
        );

        DB::transaction(function () use ($user, $company, $data, $requestedRole, $moduleSync): void {
            $storedPermissions = DB::table('company_user')
                ->where('company_id', $company->id)
                ->where('user_id', $user->id)
                ->value('permissions');
            $permissions = array_replace(
                $this->decodePermissions($storedPermissions),
                $this->companyPermissionsFromModuleSync($moduleSync),
            );

            $user->update(['name' => $data['name']]);
            $user->companies()->updateExistingPivot($company->id, [
                'role' => $requestedRole,
                'is_active' => true,
                'permissions' => json_encode($permissions),
            ]);
        });
    }

    public function sendInvitation(array $provisioned, string $invitedBy): bool
    {
        return $this->activation->send(
            $provisioned['user'],
            $provisioned['activation_token'],
            $invitedBy,
        );
    }

    public function resendInvitation(User $user, string $invitedBy): array
    {
        $token = $this->activation->issue($user);
        $activationUrl = route('activation.show', ['user' => $user->id, 'token' => $token]);
        $emailSent = $this->activation->send($user, $token, $invitedBy);

        return [
            'email_sent' => $emailSent,
            'activation_url' => $emailSent ? null : $activationUrl,
        ];
    }

    public function buildAccessMessage(User $user, string $password, ?string $companyName): string
    {
        $loginUrl = route('login');
        $lines = [
            'Accès Fiducia',
            $companyName ? "Entreprise : {$companyName}" : null,
            "Identifiant : {$user->email}",
            "Mot de passe : {$password}",
            "Connexion : {$loginUrl}",
        ];

        return implode("\n", array_filter($lines, fn (?string $line) => $line !== null));
    }

    private function buildModuleSync(array $moduleIds, array $modulePermissions): array
    {
        $moduleIds = array_values(array_unique(array_filter(array_map('intval', $moduleIds))));
        $modules = SystemModule::query()
            ->where('is_active', true)
            ->whereIn('id', $moduleIds)
            ->get();

        if ($moduleIds === [] || $modules->count() !== count($moduleIds)) {
            throw new \RuntimeException('Un ou plusieurs modules sont invalides ou inactifs.');
        }

        $permissions = collect($modulePermissions)
            ->keyBy(fn (array $permission) => (int) $permission['module_id']);
        $moduleSync = [];

        foreach ($modules as $module) {
            $permission = $permissions->get($module->id, []);
            $canView = (bool) ($permission['can_view'] ?? true);
            $moduleSync[$module->id] = [
                'can_view' => $canView,
                'can_create' => $canView && (bool) ($permission['can_create'] ?? false),
                'can_edit' => $canView && (bool) ($permission['can_edit'] ?? false),
                'can_delete' => $canView && (bool) ($permission['can_delete'] ?? false),
            ];
        }

        foreach ($permissions as $moduleId => $_permission) {
            if (! array_key_exists((int) $moduleId, $moduleSync)) {
                throw new \RuntimeException('Les permissions doivent correspondre aux modules sélectionnés.');
            }
        }

        return $moduleSync;
    }

    private function companyPermissionsFromModuleSync(array $moduleSync): array
    {
        $moduleCodes = SystemModule::query()
            ->whereIn('id', array_keys($moduleSync))
            ->pluck('code', 'id');
        $modules = [];

        foreach ($moduleSync as $moduleId => $permissions) {
            $code = $moduleCodes->get($moduleId);
            if ($code !== null) {
                $modules[$code] = $permissions;
            }
        }

        return ['modules' => $modules];
    }

    private function decodePermissions(mixed $permissions): array
    {
        if (is_array($permissions)) {
            return $permissions;
        }

        if (! is_string($permissions) || $permissions === '') {
            return [];
        }

        $decoded = json_decode($permissions, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function isCompanyAdminFor(User $user, Company $company): bool
    {
        if (($user->type ?? null) === 'CABINET') {
            $context = app(TenantCompanyAccessService::class)->resolveAccess($user, $company);

            return $context?->source === 'cabinet_mandate'
                && $context->allows('company.manage_members');
        }

        return $user->companies()
            ->where('companies.id', $company->id)
            ->where('companies.is_active', true)
            ->wherePivot('is_active', true)
            ->wherePivotIn('role', ['admin', 'admin-company'])
            ->exists();
    }
}
