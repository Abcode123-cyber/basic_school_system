<?php

namespace App\Services;

use App\Models\School;
use App\Models\User;
use App\Notifications\AccountSetupNotification;
use Illuminate\Support\Facades\Password;

class Invitations
{
    public function __construct(protected PlatformSettings $settings) {}

    public static function hours(): int
    {
        return (int) app(PlatformSettings::class)->get('invitation_expiry_hours', 72);
    }

    /** Create a single-use link and email it. Throws if the mailer fails; callers report that honestly. */
    public function send(User $user, ?School $school = null, string $purpose = 'invite'): void
    {
        $hours = self::hours();
        config(['auth.passwords.invitations.expire' => $hours * 60]);
        $token = Password::broker('invitations')->createToken($user);
        $user->notify(new AccountSetupNotification($token, $school?->name, $purpose, $hours));
    }

    /** True when the configured mailer cannot actually deliver (log/array drivers). */
    public static function mailerIsNotDelivering(): bool
    {
        return in_array(config('mail.default'), ['log', 'array'], true);
    }
}
