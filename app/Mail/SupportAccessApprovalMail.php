<?php

namespace App\Mail;

use App\Models\SupportAccessRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SupportAccessApprovalMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public SupportAccessRequest $supportRequest,
        public string $reviewUrl,
    ) {}

    public function build(): self
    {
        return $this->subject('FIDUCIA AFRIC - Demande d’assistance à distance')
            ->view('emails.support-access-approval');
    }
}
