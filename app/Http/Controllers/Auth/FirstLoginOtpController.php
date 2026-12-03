<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\FirstLoginOtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;

class FirstLoginOtpController extends Controller
{
    public function show(Request $request)
    {
        abort_unless(
            $request->user()->first_login_otp_required && ! $request->user()->first_login_otp_verified_at,
            404,
        );

        return Inertia::render('Auth/VerifyFirstLoginOtp', [
            'email' => $this->maskEmail($request->user()->email),
            'status' => $request->session()->get('status'),
            'error' => $request->session()->get('otp_error'),
        ]);
    }

    public function verify(Request $request, FirstLoginOtpService $otpService)
    {
        $validated = $request->validate([
            'code' => ['required', 'digits:6'],
        ]);

        if (! $otpService->verify($request->user(), $validated['code'])) {
            return back()->withErrors([
                'code' => 'Code invalide ou expiré. Demandez un nouveau code et réessayez.',
            ]);
        }

        return redirect()->intended(route('dashboard'));
    }

    public function resend(Request $request, FirstLoginOtpService $otpService)
    {
        abort_unless(
            $request->user()->first_login_otp_required && ! $request->user()->first_login_otp_verified_at,
            404,
        );

        if (! $otpService->issue($request->user())) {
            return back()->with('otp_error', 'Le code n’a pas pu être envoyé. Vérifiez la configuration e-mail puis réessayez.');
        }

        return back()->with('status', 'Un nouveau code a été envoyé à votre adresse e-mail.');
    }

    private function maskEmail(string $email): string
    {
        [$name, $domain] = explode('@', $email, 2);

        return substr($name, 0, 1).str_repeat('*', max(strlen($name) - 1, 2)).'@'.$domain;
    }
}
