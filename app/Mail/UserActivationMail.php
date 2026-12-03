<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class UserActivationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $activationUrl,
        public string $invitedBy,
    ) {}

    public function build(): self
    {
        return $this->subject('FIDUCIA AFRIC - Activez votre compte')
            ->view('emails.user-activation');
    }
}
