<?php

namespace App\Services;

use App\Models\PasswordResetOtp;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PasswordResetOtpService
{
    public const EXPIRY_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly PasswordResetOtpDeliveryService $delivery,
    ) {}

    /**
     * Issue a new password-reset OTP for an eligible account and deliver it.
     * Always returns silently without leaking whether the account exists.
     */
    public function request(string $email): void
    {
        $normalizedEmail = $this->normalizeEmail($email);
        $user = $this->findActiveUser($normalizedEmail);

        if (! $user) {
            return;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $now = now();

        PasswordResetOtp::query()->updateOrCreate(
            ['email' => $normalizedEmail],
            [
                'code_hash' => $this->hashCode($code),
                'expires_at' => $now->copy()->addMinutes(self::EXPIRY_MINUTES),
                'attempts' => 0,
            ],
        );

        if (! $this->delivery->send($normalizedEmail, $code)) {
            PasswordResetOtp::query()->where('email', $normalizedEmail)->delete();
        }
    }

    /**
     * Verify the OTP and reset the password atomically in a single transaction.
     */
    public function resetPassword(string $email, string $code, string $newPassword): bool
    {
        $normalizedEmail = $this->normalizeEmail($email);

        return DB::transaction(function () use ($normalizedEmail, $code, $newPassword): bool {
            $challenge = PasswordResetOtp::query()
                ->where('email', $normalizedEmail)
                ->lockForUpdate()
                ->first();

            if (! $challenge) {
                return false;
            }

            if (now()->greaterThanOrEqualTo($challenge->expires_at) || $challenge->attempts >= self::MAX_ATTEMPTS) {
                $challenge->delete();

                return false;
            }

            if (! hash_equals($challenge->code_hash, $this->hashCode($code))) {
                $attempts = $challenge->attempts + 1;
                if ($attempts >= self::MAX_ATTEMPTS) {
                    $challenge->delete();
                } else {
                    $challenge->update(['attempts' => $attempts]);
                }

                return false;
            }

            $user = $this->findActiveUser($normalizedEmail);
            if (! $user) {
                $challenge->delete();

                return false;
            }

            $user->forceFill([
                'password' => Hash::make($newPassword),
                'remember_token' => Str::random(60),
            ])->save();

            $challenge->delete();

            event(new PasswordReset($user));

            return true;
        });
    }

    public function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private function findActiveUser(string $normalizedEmail): ?User
    {
        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->first();

        if (! $user) {
            return null;
        }

        $isActive = $user->getAttribute('is_active');
        if ($isActive !== null && ! (bool) $isActive) {
            return null;
        }

        return $user;
    }

    private function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
