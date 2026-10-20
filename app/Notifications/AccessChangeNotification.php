<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccessChangeNotification extends Notification
{
    public function __construct(public string $subjectLine, public string $message) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->subjectLine)->greeting("Hello {$notifiable->name},")->line($this->message)
            ->line('If you think this is a mistake, contact your school administrator or platform support.');
    }
}
