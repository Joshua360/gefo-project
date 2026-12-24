<?php

namespace App\Modules\IdentityAdministration\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the super admin that an invitee's link expired and they want a new one (ST1). */
final class InvitationWasRequested extends Notification
{
    public function __construct(
        private readonly User $invitee,
        private readonly string $usersUrl,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->invitee->name} asks for a new invitation")
            ->line("{$this->invitee->name} ({$this->invitee->email}) tried to accept their invitation to the GEF Kenya portal, but the link had expired.")
            ->line('If they should still join, send them a new one from the Users screen.')
            ->action('Open Users', $this->usersUrl);
    }
}
