<?php

namespace App\Services;

use App\Mail\PasswordResetOtpMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class PasswordResetOtpDeliveryService
{
    public function send(string $email, string $code): bool
    {
        try {
            $usesAppsScript = filled(config('services.google_apps_script.url'))
                && filled(config('services.google_apps_script.token'));

            $mailer = $usesAppsScript ? Mail::mailer('apps-script') : Mail::mailer();
            $mailer->to($email)->send(new PasswordResetOtpMail($code));

            return true;
        } catch (\Throwable $exception) {
            Log::warning('Échec de l’envoi du code OTP de réinitialisation de mot de passe.', [
                'exception_class' => $exception::class,
            ]);

            return false;
        }
    }
}
