<?php

namespace App\Mail;

use App\Models\SupportAccessRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SupportAccessDecisionMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public SupportAccessRequest $supportRequest,
        public bool $approved,
    ) {}

    public function build(): self
    {
        return $this->subject($this->approved
            ? 'FIDUCIA AFRIC - Accès support approuvé'
            : 'FIDUCIA AFRIC - Demande d’assistance refusée')
            ->view('emails.support-access-decision');
    }
}
