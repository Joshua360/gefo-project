<?php

namespace App\Modules\ProjectPortfolio\GefSync\Notifications;

use App\Modules\ProjectPortfolio\Filament\Resources\ReviewItems\ReviewItemResource;
use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunResource;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the person who started a run how it went. */
final class GefSyncRunFinished extends Notification
{
    /**
     * @param  list<string>  $problems
     * @param  list<string>  $reconciliation  summary lines of the reconciliation report
     */
    public function __construct(
        public readonly SyncRun $run,
        public readonly array $problems,
        public readonly array $reconciliation,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $run = $this->run;
        $mail = (new MailMessage)->subject(match ($run->status) {
            SyncStatus::Failed => "Your GEF sync (run #{$run->id}) failed",
            SyncStatus::UpToDate => "Your GEF sync (run #{$run->id}): already up to date",
            default => "Your GEF sync (run #{$run->id}) is done",
        });

        $mail->greeting($run->status === SyncStatus::Failed ? 'Your GEF sync failed' : 'Your GEF sync has finished');

        if ($run->status === SyncStatus::Failed) {
            $mail->error();
        }

        if ($run->status === SyncStatus::Succeeded) {
            $mail->line("Kenyan activities read: {$run->activities}, skipped: {$run->activities_skipped}.")
                ->line("New projects (drafts): {$run->projects_created}. Changes applied: {$run->changes_applied}. Waiting for review: {$run->changes_pending}. Conflicts: {$run->conflicts}.");
        } elseif ($run->status === SyncStatus::UpToDate) {
            $mail->line("GEF's files have not changed since the last run.");
        }

        foreach ([...$this->problems, ...$this->reconciliation] as $line) {
            $mail->line($line);
        }

        // DC1: when the run left something to decide, the message leads to the review queue.
        return $run->status === SyncStatus::Succeeded && $run->changes_pending + $run->conflicts > 0
            ? $mail->action('Open the review queue', ReviewItemResource::getUrl(panel: 'admin'))
            : $mail->action('Open GEF sync', SyncRunResource::getUrl(panel: 'admin'));
    }
}
