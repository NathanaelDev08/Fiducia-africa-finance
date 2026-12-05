<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class SystemAlertNotification extends Notification
{
    public function __construct(private readonly array $alert)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return $this->alert;
    }

    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
