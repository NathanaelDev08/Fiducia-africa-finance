<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class PasswordResetOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $code,
    ) {}

    public function build(): self
    {
        return $this->subject('FIDUCIA AFRIC - Code de réinitialisation du mot de passe')
            ->view('emails.password-reset-otp');
    }
}
