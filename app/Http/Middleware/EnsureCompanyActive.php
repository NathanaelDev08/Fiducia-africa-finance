<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $company = $request->attributes->get('company');
        $access = $request->attributes->get('tenant_access');

        if (! $company || ! $access || $access->company->id !== $company->id) {
            abort(403, 'Aucune entreprise active sélectionnée.');
        }

        $routeCompany = $request->route('company');
        $routeCompanyId = $routeCompany instanceof \App\Models\Company
            ? $routeCompany->id
            : (is_numeric($routeCompany) ? (int) $routeCompany : null);
        $requestedCompanyId = $request->input('company_id');
        if (($routeCompanyId !== null && $routeCompanyId !== $company->id)
            || ($requestedCompanyId !== null && (string) $requestedCompanyId !== (string) $company->id)) {
            app(\App\Services\TenantAuditService::class)->record(
                $request->user(),
                $company,
                'company.scope_mismatch',
                $request->path(),
                'denied',
                [
                    'requested_company_id' => $requestedCompanyId,
                    'route_company_id' => $routeCompanyId,
                ],
            );
            abort(403, 'La société demandée ne correspond pas au contexte autorisé.');
        }

        app(\App\Services\TenantAuditService::class)->record(
            $request->user(),
            $company,
            'company.accessed',
            $request->route()?->getName() ?? $request->path(),
            'success',
            ['method' => $request->method()],
        );

        return $next($request);
    }
}
