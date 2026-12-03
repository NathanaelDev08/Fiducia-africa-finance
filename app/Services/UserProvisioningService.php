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
        $emailSent = $this->sendInvitation($provisioned, $invitedBy->name);

        return ['user' => $provisioned['user'], 'email_sent' => $emailSent];
    }

    public function provisionUser(array $data, User $invitedBy): array
    {
        $companyId = (int) ($data['company_id'] ?? 0);
        $requestedRole = (string) ($data['role'] ?? 'employee');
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

        if (! $invitedBy->isSuperAdmin() && $requestedRole === 'admin-company') {
            throw new \RuntimeException('Un administrateur d’entreprise ne peut pas créer un autre administrateur.');
        }

        $moduleIds = array_values(array_unique(array_filter(array_map('intval', $data['modules'] ?? []))));
        $modules = SystemModule::query()
            ->where('is_active', true)
            ->whereIn('id', $moduleIds)
            ->get();

        if ($moduleIds === [] || $modules->count() !== count($moduleIds)) {
            throw new \RuntimeException('Un ou plusieurs modules sont invalides ou inactifs.');
        }

        $permissions = collect($data['module_permissions'] ?? [])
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

        $user = User::create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'password' => Hash::make(Str::random(64)),
            'email_verified_at' => null,
            'must_change_password' => true,
            'is_active' => true,
            'first_login_otp_required' => true,
        ]);

        $pivotRole = $requestedRole === 'admin-company' ? 'admin' : $requestedRole;
        $user->companies()->attach($company->id, [
            'role' => $pivotRole,
            'is_active' => true,
        ]);

        $role = Role::firstOrCreate(['name' => $requestedRole, 'guard_name' => 'web']);
        $user->syncRoles([$role]);
        $user->modules()->sync($moduleSync);

        return [
            'user' => $user,
            'activation_token' => $this->activation->issue($user),
        ];
    }

    public function sendInvitation(array $provisioned, string $invitedBy): bool
    {
        return $this->activation->send(
            $provisioned['user'],
            $provisioned['activation_token'],
            $invitedBy,
        );
    }

    public function resendInvitation(User $user, string $invitedBy): bool
    {
        $token = $this->activation->issue($user);

        return $this->activation->send($user, $token, $invitedBy);
    }

    private function isCompanyAdminFor(User $user, Company $company): bool
    {
        return $user->companies()
            ->where('companies.id', $company->id)
            ->where('companies.is_active', true)
            ->wherePivot('is_active', true)
            ->wherePivotIn('role', ['admin', 'admin-company'])
            ->exists();
    }
}
