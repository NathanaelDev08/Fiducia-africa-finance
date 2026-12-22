<?php
namespace App\Http\Middleware;
use App\Models\SystemModule;
use Closure;
use Illuminate\Http\Request;
class CheckModuleAccess
{
    public function handle(Request $request, Closure $next, string $code)
    {
        $user = $request->user();
        if (!$user) abort(401);
        if ($user->isSuperAdmin()) return $next($request);

        $requiredPermissions = $this->requiredPermissions($request);
        $tenantAccess = $request->attributes->get('tenant_access');

        if ($tenantAccess?->source === 'cabinet_mandate') {
            foreach ($requiredPermissions as $permission) {
                abort_unless(
                    $tenantAccess->allowsModule($code, $permission),
                    403,
                    'Les permissions du mandat ne permettent pas cette action.'
                );
            }

            return $next($request);
        }

        if ($tenantAccess?->source === 'company_membership'
            && array_key_exists('modules', $tenantAccess->permissions)) {
            foreach ($requiredPermissions as $permission) {
                abort_unless(
                    $tenantAccess->allowsModule($code, $permission),
                    403,
                    'Les permissions de cette société ne permettent pas cette action.'
                );
            }

            return $next($request);
        }

        $mod = SystemModule::where('code', $code)->first();

        if ($mod?->is_base_module && $requiredPermissions === ['can_view']) {
            return $next($request);
        }

        abort_unless($user->hasModule($code), 403, 'Accès à ce module non autorisé.');

        foreach (array_diff($requiredPermissions, ['can_view']) as $permission) {
            abort_unless(
                $user->hasModulePermission($code, $permission),
                403,
                'Vous ne disposez pas des droits nécessaires pour cette action.'
            );
        }

        return $next($request);
    }

    private function requiredPermissions(Request $request): array
    {
        return match (strtoupper($request->method())) {
            'GET', 'HEAD', 'OPTIONS' => ['can_view'],
            'PUT', 'PATCH' => ['can_view', 'can_edit'],
            'DELETE' => ['can_view', 'can_delete'],
            'POST' => $this->postPermissions($request),
            default => abort(405),
        };
    }

    private function postPermissions(Request $request): array
    {
        $action = strtolower((string) $request->route()?->getActionMethod());

        if ($action === 'storephoto') {
            return ['can_view', 'can_edit'];
        }

        if (str_starts_with($action, 'import')) {
            return ['can_view', 'can_create', 'can_edit'];
        }

        if (str_starts_with($action, 'store') || str_starts_with($action, 'generate')) {
            return ['can_view', 'can_create'];
        }

        return ['can_view', 'can_edit'];
    }
}
