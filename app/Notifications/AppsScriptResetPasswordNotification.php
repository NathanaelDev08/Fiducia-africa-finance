<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class AppsScriptResetPasswordNotification extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        return parent::toMail($notifiable)->mailer('apps-script');
    }
}
