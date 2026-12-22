<?php

namespace App\Services;

use App\Models\Cabinet;
use App\Models\Company;
use App\Models\SystemModule;
use App\Models\User;
use App\Support\TenantAccessContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class TenantCompanyAccessService
{
    public function __construct(private readonly TenantProvisioningService $provisioning) {}

    public function accessibleCompanies(User $user): Collection
    {
        $companies = Company::query()
            ->where('companies.is_active', true)
            ->where('companies.is_blocked', false)
            ->whereNull('companies.archived_at');

        if ($user->isSuperAdmin()) {
            return $companies->orderBy('companies.name')->get();
        }

        if (($user->type ?? 'COMPANY') === 'CABINET') {
            return $companies
                ->whereHas('cabinetAccess', function ($query) use ($user): void {
                    $query->where('cabinet_company_access.is_active', true)
                        ->whereColumn('cabinet_company_access.cabinet_id', 'companies.cabinet_id')
                        ->where(function ($query): void {
                            $query->where('companies.management_mode', '!=', 'SELF_MANAGED')
                                ->orWhere('cabinet_company_access.mandate', true);
                        })
                        ->whereExists(function ($query) use ($user): void {
                            $query->selectRaw('1')
                                ->from('cabinet_memberships')
                                ->join('cabinets', 'cabinets.id', '=', 'cabinet_memberships.cabinet_id')
                                ->whereColumn('cabinet_memberships.cabinet_id', 'cabinet_company_access.cabinet_id')
                                ->where('cabinet_memberships.user_id', $user->id)
                                ->where('cabinet_memberships.is_active', true)
                                ->where('cabinets.status', 'active');
                        });
                })
                ->orderBy('companies.name')
                ->get();
        }

        return $user->companies()
            ->wherePivot('is_active', true)
            ->where('companies.is_active', true)
            ->where('companies.is_blocked', false)
            ->orderBy('companies.name')
            ->get();
    }

    public function resolveAccess(User $user, int|Company $company): ?TenantAccessContext
    {
        $companyId = $company instanceof Company ? $company->id : $company;
        $resolvedCompany = Company::query()
            ->whereKey($companyId)
            ->where('is_active', true)
            ->where('is_blocked', false)
            ->whereNull('archived_at')
            ->first();

        if (! $resolvedCompany) {
            return null;
        }

        if ($user->isSuperAdmin()) {
            return new TenantAccessContext($resolvedCompany, 'system_admin', 'super-admin');
        }

        if (($user->type ?? 'COMPANY') === 'COMPANY') {
            $membership = DB::table('company_user')
                ->where('company_id', $resolvedCompany->id)
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->first(['role', 'permissions']);

            if ($membership) {
                return new TenantAccessContext(
                    $resolvedCompany,
                    'company_membership',
                    $membership->role,
                    $this->decodePermissions($membership->permissions),
                );
            }

            return null;
        }

        return $this->resolveCabinetAccess($user, $resolvedCompany);
    }

    public function resolveCabinetAccess(User $user, Company $company): ?TenantAccessContext
    {
        if (($user->type ?? null) !== 'CABINET' || ! $company->cabinet_id || $company->is_blocked) {
            return null;
        }

        $access = DB::table('cabinet_company_access')
            ->join('cabinet_memberships', 'cabinet_memberships.cabinet_id', '=', 'cabinet_company_access.cabinet_id')
            ->join('cabinets', 'cabinets.id', '=', 'cabinet_memberships.cabinet_id')
            ->where('cabinet_company_access.company_id', $company->id)
            ->where('cabinet_company_access.cabinet_id', $company->cabinet_id)
            ->where('cabinet_company_access.is_active', true)
            ->where('cabinet_memberships.user_id', $user->id)
            ->where('cabinet_memberships.is_active', true)
            ->where('cabinets.status', 'active')
            ->first([
                'cabinet_company_access.access_level',
                'cabinet_company_access.permissions',
                'cabinet_company_access.mandate',
                'cabinet_memberships.role',
                'cabinet_memberships.permissions as membership_permissions',
            ]);

        if (! $access
            || ($company->management_mode === 'SELF_MANAGED' && ! $access->mandate)) {
            return null;
        }

        $permissions = $this->decodePermissions($access->permissions);
        if ($access->access_level === 'full') {
            $permissions['company']['manage_company'] ??= true;
            $permissions['company']['manage_members'] ??= true;
        }
        $membershipPermissions = $this->decodePermissions($access->membership_permissions);
        $permissions = $membershipPermissions !== []
            ? $this->intersectPermissions($permissions, $membershipPermissions)
            : $this->permissionsForCabinetRole($permissions, $access->role);

        return new TenantAccessContext(
            $company,
            'cabinet_mandate',
            $access->role,
            $permissions,
        );
    }

    public function createCabinet(string $name): Cabinet
    {
        return DB::transaction(function () use ($name): Cabinet {
            $cabinet = Cabinet::create(['name' => $name, 'status' => 'active']);
            $this->ensureCabinetCompany($cabinet);

            return $cabinet->fresh('company');
        });
    }

    public function ensureCabinetCompany(Cabinet $cabinet, ?int $createdBy = null): Company
    {
        return DB::transaction(function () use ($cabinet, $createdBy): Company {
            $lockedCabinet = Cabinet::query()->whereKey($cabinet->id)->lockForUpdate()->firstOrFail();
            if ($lockedCabinet->company_id) {
                $company = Company::query()->findOrFail($lockedCabinet->company_id);
                if ($company->cabinet_id !== $lockedCabinet->id) {
                    throw new \LogicException('La société comptable existante est liée à un autre cabinet.');
                }

                return $company;
            }

            $company = $this->provisioning->createCompany([
                'name' => mb_substr($lockedCabinet->name, 0, 220).' (cabinet '.$lockedCabinet->id.')',
                'short_name' => mb_substr($lockedCabinet->name, 0, 20),
                'tax_regime' => 'reel_simplifie',
                'currency' => 'XOF',
                'timezone' => 'Africa/Abidjan',
            ], $createdBy);
            $company->update([
                'cabinet_id' => $lockedCabinet->id,
                'management_mode' => 'CABINET_MANAGED',
            ]);

            DB::table('cabinet_company_access')->updateOrInsert(
                ['cabinet_id' => $lockedCabinet->id, 'company_id' => $company->id],
                [
                    'access_level' => 'full',
                    'permissions' => json_encode($this->permissionsForLevel('full')),
                    'mandate' => true,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );

            $lockedCabinet->company()->associate($company);
            $lockedCabinet->save();

            return $company->fresh();
        });
    }

    public function permissionsForLevel(string $level): array
    {
        $permissions = ['company' => [
            'manage_company' => $level === 'full',
            'manage_members' => $level === 'full',
        ]];
        $modules = SystemModule::query()->where('is_active', true)->pluck('code')->all();

        foreach ($modules as $module) {
            $canView = $level === 'read'
                || $level === 'full'
                || ($level === 'accounting' && $module === 'accounting');
            $canWrite = $level === 'full' || ($level === 'accounting' && $module === 'accounting');
            $permissions['modules'][$module] = [
                'can_view' => $canView,
                'can_create' => $canWrite,
                'can_edit' => $canWrite,
                'can_delete' => $canWrite,
            ];
        }

        return $permissions;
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

    private function intersectPermissions(array $granted, array $member): array
    {
        $effective = [];
        foreach ($granted as $key => $value) {
            if (is_array($value)) {
                $memberValue = $member[$key] ?? [];
                if (is_array($memberValue)) {
                    $effective[$key] = $this->intersectPermissions($value, $memberValue);
                }

                continue;
            }

            $effective[$key] = (bool) $value && (bool) ($member[$key] ?? false);
        }

        return $effective;
    }

    private function permissionsForCabinetRole(array $granted, ?string $role): array
    {
        if (in_array($role, ['owner', 'admin'], true)) {
            return $granted;
        }

        $permissions = [
            'company' => ['manage_company' => false, 'manage_members' => false],
            'modules' => [],
        ];
        foreach ($granted['modules'] ?? [] as $module => $modulePermissions) {
            $permissions['modules'][$module] = [
                'can_view' => (bool) ($modulePermissions['can_view'] ?? false),
                'can_create' => false,
                'can_edit' => false,
                'can_delete' => false,
            ];
        }

        return $permissions;
    }
}
