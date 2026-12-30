<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\PasswordResetOtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetOtpController extends Controller
{
    public const SESSION_EMAIL_KEY = 'password_reset_otp_email';

    public const NEUTRAL_STATUS_MESSAGE = 'Si cette adresse correspond à un compte actif, un code de vérification à 6 chiffres vient d’être envoyé.';

    public function __construct(
        private readonly PasswordResetOtpService $otpService,
    ) {}

    /**
     * Display the OTP password reset request view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/ForgotPassword', [
            'status' => session('status'),
        ]);
    }

    /**
     * Handle an incoming OTP password reset request with neutral responses.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        $email = $this->otpService->normalizeEmail($validated['email']);
        $this->otpService->request($email);

        $request->session()->put(self::SESSION_EMAIL_KEY, $email);

        return redirect()
            ->route('password.otp.form')
            ->with('status', self::NEUTRAL_STATUS_MESSAGE);
    }

    /**
     * Display the OTP verification and new-password form.
     */
    public function showVerify(Request $request): Response|RedirectResponse
    {
        $email = $request->session()->get(self::SESSION_EMAIL_KEY);
        if (! is_string($email) || $email === '') {
            return redirect()->route('password.request');
        }

        return Inertia::render('Auth/VerifyPasswordResetOtp', [
            'email' => $email,
            'status' => session('status'),
        ]);
    }

    /**
     * Validate the OTP and password, resetting atomically on success.
     *
     * @throws ValidationException
     */
    public function verify(Request $request): RedirectResponse
    {
        $email = $request->session()->get(self::SESSION_EMAIL_KEY);
        if (! is_string($email) || $email === '') {
            return redirect()->route('password.request');
        }

        $validated = $request->validate([
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ], [
            'code.digits' => 'Le code doit contenir exactement 6 chiffres.',
        ]);

        if (! $this->otpService->resetPassword($email, $validated['code'], $validated['password'])) {
            throw ValidationException::withMessages([
                'code' => ['Code invalide, expiré ou déjà utilisé. Veuillez vérifier le code ou demander un nouveau code.'],
            ]);
        }

        $request->session()->forget(self::SESSION_EMAIL_KEY);

        return redirect()
            ->route('login')
            ->with('status', 'Votre mot de passe a été réinitialisé. Vous pouvez maintenant vous connecter.');
    }
}
