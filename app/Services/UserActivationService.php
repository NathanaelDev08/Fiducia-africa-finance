<?php

namespace App\Services;

use App\Mail\UserActivationMail;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class UserActivationService
{
    public function issue(User $user): string
    {
        $token = Str::random(64);

        $user->forceFill([
            'activation_token_hash' => hash('sha256', $token),
            'activation_expires_at' => now()->addHours(24),
        ])->save();

        return $token;
    }

    public function send(User $user, string $token, string $invitedBy): bool
    {
        $url = route('activation.show', ['user' => $user->id, 'token' => $token]);

        try {
            Mail::to($user->email)->send(new UserActivationMail($user, $url, $invitedBy));

            return true;
        } catch (\Throwable $exception) {
            Log::error('Échec de l’envoi de l’invitation utilisateur.', [
                'user_id' => $user->id,
                'exception' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    public function isValid(User $user, string $token): bool
    {
        return $user->activation_token_hash !== null
            && $user->activation_expires_at?->isFuture()
            && hash_equals($user->activation_token_hash, hash('sha256', $token));
    }
}
