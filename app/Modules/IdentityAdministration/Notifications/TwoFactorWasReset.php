<?php

namespace App\Modules\IdentityAdministration\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells someone the super admin reset their two-factor (SA2). */
final class TwoFactorWasReset extends Notification
{
    /** Sends it without undoing the reset if the mail server fails. */
    public static function sendTo(User $user): void
    {
        rescue(static fn () => $user->notify(new self));
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Two-factor was reset on your GEF Kenya portal account')
            ->line("The portal's super admin reset two-factor sign-in on your account and signed you out everywhere.")
            ->line('Next time you sign in, set it up again with the authenticator app on your phone, and keep the new recovery codes somewhere safe.')
            ->line("If you didn't ask for this, tell the super admin straight away.");
    }
}
