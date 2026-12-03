<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserActivationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

class AccountActivationController extends Controller
{
    public function show(User $user, string $token, UserActivationService $activation)
    {
        abort_unless($activation->isValid($user, $token), 410, 'Ce lien d’activation est invalide ou expiré.');

        return Inertia::render('Auth/ActivateAccount', [
            'userId' => $user->id,
            'token' => $token,
            'email' => $user->email,
        ]);
    }

    public function store(Request $request, User $user, UserActivationService $activation)
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'password' => [
                'required',
                'confirmed',
                Password::min(8)->letters()->mixedCase()->numbers()->symbols()->uncompromised(),
            ],
        ]);

        abort_unless($activation->isValid($user, $validated['token']), 410, 'Ce lien d’activation est invalide ou expiré.');

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'email_verified_at' => now(),
            'must_change_password' => false,
            'password_changed_at' => now(),
            'activation_token_hash' => null,
            'activation_expires_at' => null,
            'first_login_otp_required' => true,
            'first_login_otp_verified_at' => null,
        ])->save();

        return redirect()->route('login')->with('status', 'Compte activé. Vous pouvez maintenant vous connecter.');
    }
}
