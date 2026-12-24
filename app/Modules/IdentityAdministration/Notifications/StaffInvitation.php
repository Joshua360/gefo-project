<?php

namespace App\Modules\IdentityAdministration\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/** The email inviting someone to the GEF Kenya portal (ST1). */
final class StaffInvitation extends Notification
{
    public function __construct(
        #[SensitiveParameter] private readonly string $link,
        private readonly int $validForHours,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your invitation to the GEF Kenya portal')
            ->line("You've been invited to the GEF Kenya portal, which tracks the GEF projects in Kenya.")
            ->line('Choose a password, then set up two-factor sign-in with an authenticator app on your phone.')
            ->action('Accept the invitation', $this->link)
            ->line("The link works once, within {$this->validForHours} hours. If it has expired, ask the portal's super admin for a new one.")
            ->line("If you weren't expecting this, you can ignore it.");
    }
}
