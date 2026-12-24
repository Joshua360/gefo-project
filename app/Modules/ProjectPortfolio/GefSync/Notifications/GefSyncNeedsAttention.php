<?php

namespace App\Modules\ProjectPortfolio\GefSync\Notifications;

use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunResource;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the super admins and the alert addresses that a sync run needs attention. */
final class GefSyncNeedsAttention extends Notification
{
    /** @param  list<string>  $problems */
    public function __construct(
        public readonly SyncRun $run,
        public readonly array $problems,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->error()
            ->subject("GEF sync run #{$this->run->id} needs attention")
            ->greeting('The GEF sync needs attention')
            ->line("GEF sync run #{$this->run->id} ({$this->run->trigger->label()}) ended as \"{$this->run->status->label()}\".");

        foreach ($this->problems as $problem) {
            $mail->line($problem);
        }

        return $mail
            ->action('Open GEF sync', SyncRunResource::getUrl(panel: 'admin'))
            ->line("The GEF sync screen has the run's details, and a retry. To list the projects that differ from GEF's feed, run php artisan gef:reconciliation.");
    }
}
