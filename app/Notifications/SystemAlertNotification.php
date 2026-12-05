<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SystemAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly array $alert)
    {
    }

    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if (!empty($notifiable->email)) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage())
            ->subject('Nouvelle alerte FIDUCIA')
            ->greeting('Bonjour ' . ($notifiable->name ?? '') . ',')
            ->line($this->alert['message']);

        if (!empty($this->alert['link'])) {
            $message->action('Consulter', url($this->alert['link']));
        }

        return $message;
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
