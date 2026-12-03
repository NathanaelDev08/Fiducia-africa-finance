<?php

namespace App\Services;

use App\Mail\FirstLoginOtpMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class FirstLoginOtpService
{
    public function issue(User $user): bool
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $now = now();

        DB::table('user_login_otps')->updateOrInsert(
            ['user_id' => $user->id],
            [
                'code_hash' => $this->hashCode($code),
                'expires_at' => $now->copy()->addMinutes(10),
                'attempts' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );

        try {
            Mail::to($user->email)->send(new FirstLoginOtpMail($user, $code));

            return true;
        } catch (\Throwable $exception) {
            Log::error('Échec de l’envoi du code OTP de première connexion.', [
                'user_id' => $user->id,
                'exception' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    public function verify(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code): bool {
            $challenge = DB::table('user_login_otps')
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $challenge || now()->greaterThanOrEqualTo($challenge->expires_at) || $challenge->attempts >= 5) {
                DB::table('user_login_otps')->where('user_id', $user->id)->delete();

                return false;
            }

            if (! hash_equals($challenge->code_hash, $this->hashCode($code))) {
                $attempts = $challenge->attempts + 1;
                if ($attempts >= 5) {
                    DB::table('user_login_otps')->where('user_id', $user->id)->delete();
                } else {
                    DB::table('user_login_otps')
                        ->where('user_id', $user->id)
                        ->update(['attempts' => $attempts, 'updated_at' => now()]);
                }

                return false;
            }

            DB::table('user_login_otps')->where('user_id', $user->id)->delete();
            $user->forceFill(['first_login_otp_verified_at' => now()])->save();

            return true;
        });
    }

    private function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
