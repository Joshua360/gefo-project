<?php

namespace App\Modules\ProjectPortfolio\GefSync\Notifications;

use App\Modules\ProjectPortfolio\Filament\Resources\ReviewItems\ReviewItemResource;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the data clerks that the nightly sync found something that needs a
 * person (user journeys, "Notifications": all clerks after the nightly run).
 */
final class GefReviewItemsWaiting extends Notification
{
    /** @param  int  $waiting  everything open in the review queue, this run's items included */
    public function __construct(
        public readonly SyncRun $run,
        public readonly int $waiting,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $run = $this->run;

        return (new MailMessage)
            ->subject($this->waiting === 1 ? 'The GEF sync left 1 item to review' : "The GEF sync left {$this->waiting} items to review")
            ->greeting('Items wait in the review queue')
            ->line("Last night's GEF sync (run #{$run->id}) found: new projects (drafts): {$run->projects_created}. Waiting for review: {$run->changes_pending}. Conflicts: {$run->conflicts}.")
            ->line($this->waiting === 1 ? '1 item waits in the review queue.' : "{$this->waiting} items wait in the review queue, oldest first.")
            ->action('Open the review queue', ReviewItemResource::getUrl(panel: 'admin'));
    }
}
