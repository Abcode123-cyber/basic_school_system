<?php

namespace App\Notifications;

use App\Services\PlatformSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Secure, single-use link to choose a password. Never contains a password. */
class AccountSetupNotification extends Notification
{
    public function __construct(public string $token, public ?string $schoolName, public string $purpose = 'invite', public int $hours = 72) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $url = url(route('password.reset', ['token' => $this->token, 'email' => $notifiable->email, 'invite' => 1], false));
        $platform = app(PlatformSettings::class)->get('platform_name');
        $mail = (new MailMessage)->subject($this->purpose === 'recovery' ? "Regain access to {$platform}" : "Set up your {$platform} account");
        $mail->greeting("Hello {$notifiable->name},");
        $mail->line($this->purpose === 'recovery'
            ? ($this->schoolName ? "An administrator has started an access recovery for your account at {$this->schoolName}." : 'An administrator has started an access recovery for your account.')
            : ($this->schoolName ? "You have been given access to {$this->schoolName} on {$platform}." : "You have been given access to {$platform}."));
        $mail->action('Choose your password', $url);
        $mail->line("This link works once and expires in {$this->hours} hours. If you were not expecting it, ignore this email.");

        return $mail;
    }
}
