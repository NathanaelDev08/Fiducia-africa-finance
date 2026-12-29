<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\TenantCompanyAccessService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\DB;

class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;

    protected function currentCompany(Request $request): Company
    {
        $company = $request->attributes->get('company');

        abort_unless($company instanceof Company, 403, 'Aucune entreprise active sélectionnée.');

        return $company;
    }

    protected function isTenantAdmin(Request $request, Company $company): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        $tenantAccess = $request->attributes->get('tenant_access')
            ?? app(TenantCompanyAccessService::class)->resolveAccess($user, $company);

        if ($tenantAccess?->source === 'cabinet_mandate') {
            return $tenantAccess->allows('company.manage_company')
                || $tenantAccess->allows('company.manage_members');
        }

        return DB::table('company_user')
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->whereIn('role', ['admin', 'admin-company'])
            ->exists();
    }

    protected function ensureTenantAdmin(Request $request, Company $company): void
    {
        abort_unless(
            $this->isTenantAdmin($request, $company),
            403,
            'Action réservée à l’administrateur de cette entreprise.',
        );
    }

    protected function canAccessCompanyModule(
        Request $request,
        Company $company,
        string $module,
        string $permission = 'can_view',
    ): bool {
        $user = $request->user();
        if (! $user) {
            return false;
        }

        return $user->isSuperAdmin()
            || $this->isTenantAdmin($request, $company)
            || $user->hasModulePermission($module, $permission);
    }
}
