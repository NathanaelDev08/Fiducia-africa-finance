<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Services\TenantAuditService;
use App\Services\TenantCompanyAccessService;
use Closure;
use Illuminate\Http\Request;

class SetActiveCompany
{
    public function __construct(
        private readonly TenantCompanyAccessService $access,
        private readonly TenantAuditService $audit,
    ) {}

    public function handle(Request $request, Closure $next)
    {
        app()->forgetInstance('current_company');
        $request->attributes->remove('company');
        view()->share('currentCompany', null);

        if (! $request->user()) {
            return $next($request);
        }

        $user = $request->user();
        $companies = $this->access->accessibleCompanies($user);

        if ($companies->isEmpty()) {
            if ($request->session()->has('active_company_id')) {
                $blockedCompany = Company::query()
                    ->whereKey($request->session()->get('active_company_id'))
                    ->where('is_blocked', true)
                    ->first();
                $this->audit->record($user, $blockedCompany, 'company.context_denied', 'company', 'denied', [
                    'attempted_company_id' => $request->session()->get('active_company_id'),
                ]);
                auth()->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect($blockedCompany ? '/login?blocked=1' : '/login')->withErrors([
                    'email' => 'Votre accès à cette entreprise n’est plus actif. Reconnectez-vous.',
                ]);
            }

            return $next($request);
        }

        $activeCompanyId = $request->session()->get('active_company_id');
        if ($activeCompanyId === null && $companies->count() > 1) {
            $routeMiddleware = $request->route()?->gatherMiddleware() ?? [];
            if (in_array('company.required', $routeMiddleware, true)) {
                return redirect()->route('companies.choose');
            }

            return $next($request);
        }

        $activeCompany = $activeCompanyId === null
            ? $companies->first()
            : $companies->firstWhere('id', (int) $activeCompanyId);

        if (! $activeCompany) {
            $blockedCompany = $activeCompanyId
                ? Company::query()->whereKey($activeCompanyId)->where('is_blocked', true)->first()
                : null;
            $this->audit->record($user, $blockedCompany, 'company.context_denied', 'company', 'denied', [
                'attempted_company_id' => $activeCompanyId,
            ]);

            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect($blockedCompany ? '/login?blocked=1' : '/login')->withErrors([
                'email' => 'Votre accès à cette entreprise n’est plus actif. Reconnectez-vous.',
            ]);
        }

        $tenantAccess = $this->access->resolveAccess($user, $activeCompany);
        if (! $tenantAccess) {
            $this->audit->record($user, $activeCompany, 'company.context_denied', 'company', 'denied', [
                'attempted_company_id' => $activeCompany->id,
            ]);
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->withErrors([
                'email' => 'Votre accès à cette entreprise n’est plus actif. Reconnectez-vous.',
            ]);
        }

        $request->session()->put('active_company_id', $activeCompany->id);
        $request->attributes->set('company', $tenantAccess->company);
        $request->attributes->set('tenant_access', $tenantAccess);
        app()->instance('current_company', $tenantAccess->company);
        view()->share('currentCompany', $tenantAccess->company);

        return $next($request);
    }
}
