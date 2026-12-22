<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Services\TenantAuditService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AuditTenantAccess
{
    public function __construct(private readonly TenantAuditService $audit) {}

    public function handle(Request $request, Closure $next)
    {
        try {
            $response = $next($request);
        } catch (HttpExceptionInterface $exception) {
            if ($exception->getStatusCode() === 403) {
                $this->recordDenied($request);
            }

            throw $exception;
        }

        if ($response->getStatusCode() === 403) {
            $this->recordDenied($request);
        }

        return $response;
    }

    private function recordDenied(Request $request): void
    {
        $company = $request->attributes->get('company');
        if (! $company instanceof Company) {
            $routeCompany = $request->route('company');
            $company = $routeCompany instanceof Company ? $routeCompany : null;
        }

        $this->audit->record(
            $request->user(),
            $company,
            'tenant.access_denied',
            $request->route()?->getName() ?? $request->path(),
            'denied',
            ['method' => $request->method()],
        );
    }
}
