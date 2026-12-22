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
    public function accessibleCompanies(User $user): Collection
    {
        $companies = Company::query()
            ->where('companies.is_active', true)
            ->where('companies.is_blocked', false);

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
            ->first();

        if (! $resolvedCompany) {
            return null;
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

        if (($user->type ?? null) !== 'CABINET' || ! $resolvedCompany->cabinet_id) {
            return null;
        }

        $access = DB::table('cabinet_company_access')
            ->join('cabinet_memberships', 'cabinet_memberships.cabinet_id', '=', 'cabinet_company_access.cabinet_id')
            ->join('cabinets', 'cabinets.id', '=', 'cabinet_memberships.cabinet_id')
            ->where('cabinet_company_access.company_id', $resolvedCompany->id)
            ->where('cabinet_company_access.cabinet_id', $resolvedCompany->cabinet_id)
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
            || ($resolvedCompany->management_mode === 'SELF_MANAGED' && ! $access->mandate)) {
            return null;
        }

        $permissions = $this->decodePermissions($access->permissions);
        $membershipPermissions = $this->decodePermissions($access->membership_permissions);
        if ($membershipPermissions !== []) {
            $permissions = $this->intersectPermissions($permissions, $membershipPermissions);
        }

        return new TenantAccessContext(
            $resolvedCompany,
            'cabinet_mandate',
            $access->role,
            $permissions,
        );
    }

    public function createCabinet(string $name): Cabinet
    {
        return Cabinet::create(['name' => $name, 'status' => 'active']);
    }

    public function permissionsForLevel(string $level): array
    {
        $permissions = ['company' => ['manage_members' => $level === 'full']];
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
}
