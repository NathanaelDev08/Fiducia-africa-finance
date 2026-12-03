<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureFirstLoginOtp
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! $user
            || ! $user->first_login_otp_required
            || $user->first_login_otp_verified_at
            || in_array($request->route()?->getName(), [
                'otp.challenge',
                'otp.verify',
                'otp.resend',
                'logout',
            ], true)) {
            return $next($request);
        }

        return redirect()->route('otp.challenge');
    }
}
