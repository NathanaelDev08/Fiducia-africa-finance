<?php

namespace App\Http\Middleware;

use App\Models\SupportAccessAudit;
use App\Models\SupportAccessRequest;
use App\Services\SupportAccessService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EnsureSupportSession
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user?->is_support_account) {
            return $next($request);
        }

        $routeName = (string) $request->route()?->getName();
        $requestId = $request->session()->get('support_access_request_id');

        if (! $user->is_active) {
            SupportAccessRequest::query()
                ->where('support_user_id', $user->id)
                ->where('status', 'active')
                ->get()
                ->each(fn (SupportAccessRequest $supportRequest) => app(SupportAccessService::class)->expire($supportRequest));

            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        if (! $requestId) {
            if ($this->isSupportPortalRoute($routeName)
                || in_array($routeName, [
                    'otp.challenge',
                    'otp.verify',
                    'otp.resend',
                    'password.change',
                    'password.force-update',
                    'profile.edit',
                    'logout',
                ], true)) {
                return $next($request);
            }

            return redirect()->route('support.dashboard');
        }

        $supportRequest = SupportAccessRequest::query()
            ->with('company')
            ->whereKey($requestId)
            ->where('support_user_id', $user->id)
            ->first();

        if (! $supportRequest
            || $supportRequest->status !== 'active'
            || ! $supportRequest->expires_at?->isFuture()
            || ! $supportRequest->company?->is_active
            || $supportRequest->company?->is_blocked) {
            if ($supportRequest?->status === 'active') {
                app(SupportAccessService::class)->expire($supportRequest);
            }
            $request->session()->forget(['support_access_request_id', 'active_company_id']);

            return redirect()->route('support.dashboard')->with('error', 'La session d’assistance est terminée ou révoquée.');
        }

        if (! DB::table('company_user')
            ->where('company_id', $supportRequest->company_id)
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->exists()) {
            app(SupportAccessService::class)->expire($supportRequest);
            $request->session()->forget(['support_access_request_id', 'active_company_id']);

            return redirect()->route('support.dashboard')->with('error', 'Les accès temporaires du support ont été révoqués.');
        }

        abort_if(Str::startsWith($routeName, 'super-admin.'), 403, 'Le compte Support ne peut pas accéder au Super Admin.');

        if ($routeName === 'logout') {
            app(SupportAccessService::class)->endSession($supportRequest, $user);
            $request->session()->forget(['support_access_request_id', 'active_company_id']);

            return $next($request);
        }

        if ($this->isSupportPortalRoute($routeName)) {
            if ($routeName === 'support.end' || $routeName === 'support.resume') {
                $request->attributes->set('support_access_request', $supportRequest);
                return $next($request);
            }

            return redirect()->route('dashboard');
        }

        $request->session()->put('active_company_id', $supportRequest->company_id);
        $request->attributes->set('support_access_request', $supportRequest);

        try {
            $response = $next($request);
        } catch (\Throwable $exception) {
            $this->auditRequest($request, $supportRequest, 500);
            throw $exception;
        }

        $this->auditRequest($request, $supportRequest, $response->getStatusCode());

        return $response;
    }

    private function isSupportPortalRoute(string $routeName): bool
    {
        return Str::startsWith($routeName, 'support.');
    }

    private function auditRequest(Request $request, SupportAccessRequest $supportRequest, int $status): void
    {
        SupportAccessAudit::create([
            'support_access_request_id' => $supportRequest->id,
            'actor_user_id' => $request->user()?->id,
            'action' => 'tenant_request',
            'http_method' => $request->method(),
            'route_name' => $request->route()?->getName(),
            'response_status' => $status,
            'metadata' => [
                'route_parameters' => array_map(
                    fn ($value) => is_scalar($value) ? (string) $value : get_debug_type($value),
                    $request->route()?->parameters() ?? [],
                ),
            ],
            'created_at' => now(),
        ]);
    }
}
