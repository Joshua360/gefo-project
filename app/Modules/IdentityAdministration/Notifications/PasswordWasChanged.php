<?php

namespace App\Modules\IdentityAdministration\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells staff their password changed, so they notice if it wasn't them. */
final class PasswordWasChanged extends Notification
{
    /**
     * Sends it without failing the change itself: the password is already
     * saved, and a mail server problem must not look like a failed change.
     */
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
            ->subject('Your GEF Kenya portal password was changed')
            ->line('The password for your GEF Kenya portal account was just changed.')
            ->line('If you did this, you need do nothing.')
            ->line("If you didn't, tell the portal's super admin straight away: they can deactivate the account.");
    }
}
