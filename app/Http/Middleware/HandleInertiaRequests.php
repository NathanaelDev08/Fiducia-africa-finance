<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $supportRequest = $request->attributes->get('support_access_request');

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
                'isSuperAdmin' => $request->user()?->isSuperAdmin() ?? false,
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
            'companies' => $request->user() ? $request->user()->companies : [],
            'activeCompanyId' => $request->session()->get('active_company_id'),
            'supportSession' => $supportRequest ? [
                'companyName' => $supportRequest->company?->name,
                'expiresAt' => $supportRequest->expires_at?->toIso8601String(),
            ] : null,
        ];
    }
}
