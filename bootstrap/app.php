<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Derrière un reverse proxy (Caddy, Render, Fly), on fait confiance aux
        // en-têtes X-Forwarded-* pour que Laravel génère bien des URLs HTTPS.
        $middleware->trustProxies(at: '*');

        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        $middleware->web(append: [
            \App\Http\Middleware\EnsureSupportSession::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            \App\Http\Middleware\EnsurePasswordChanged::class,
            \App\Http\Middleware\SetActiveCompany::class,
            \App\Http\Middleware\EnforceCompanyBlock::class,
            \App\Http\Middleware\TrackActivity::class,
            \App\Http\Middleware\TrackSession::class,
            \App\Http\Middleware\EnsureFirstLoginOtp::class,
        ]);

        $middleware->alias([
            'super.admin' => \App\Http\Middleware\EnsureSuperAdmin::class,
            'module' => \App\Http\Middleware\CheckModuleAccess::class,
            'set_active_company' => \App\Http\Middleware\SetActiveCompany::class,
            'company.required' => \App\Http\Middleware\EnsureCompanyActive::class,
            'cabinet.member' => \App\Http\Middleware\EnsureCabinetMember::class,
            'tenant.audit' => \App\Http\Middleware\AuditTenantAccess::class,
            'role' => \App\Http\Middleware\CheckRole::class,
            'support.account' => \App\Http\Middleware\EnsureSupportAccount::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
