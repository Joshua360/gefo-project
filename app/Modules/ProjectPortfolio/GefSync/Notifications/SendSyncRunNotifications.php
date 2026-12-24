<?php

namespace App\Modules\ProjectPortfolio\GefSync\Notifications;

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\Events\SyncRunFinished;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Reconciliation\ReconciliationReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * After each run: tells whoever started it how it went, tells the clerks when
 * the nightly run left items to review, and alerts the super admins and the
 * alert addresses when something needs attention. Every alert is also logged.
 * A mail failure is reported but never fails the run.
 */
final readonly class SendSyncRunNotifications
{
    public function __construct(
        private SyncRunProblems $problems,
        private ReconciliationReport $reconciliation,
        private GefSyncSettings $settings,
    ) {}

    public function handle(SyncRunFinished $event): void
    {
        $run = $event->run;
        $problems = $this->problems->of($run);
        $starter = $run->startedBy;

        if ($problems !== []) {
            Log::warning("GEF sync run #{$run->id} needs attention.", ['problems' => $problems]);

            foreach ($this->alertRecipients($starter) as $recipient) {
                rescue(static fn () => $recipient->notify(new GefSyncNeedsAttention($run, $problems)));
            }
        }

        if ($starter !== null) {
            $summary = $run->status === SyncStatus::Failed ? [] : ($this->reconciliation->build()?->summary() ?? []);
            rescue(static fn () => $starter->notify(new GefSyncRunFinished($run, $problems, $summary)));
        }

        if ($this->leftItemsForClerks($run)) {
            $waiting = SyncChange::query()->open()->count();

            foreach ($this->clerks() as $clerk) {
                rescue(static fn () => $clerk->notify(new GefReviewItemsWaiting($run, $waiting)));
            }
        }
    }

    /** After the nightly run, every clerk hears when it found something to review; nobody started it. */
    private function leftItemsForClerks(SyncRun $run): bool
    {
        return $run->trigger === SyncTrigger::Schedule
            && $run->status === SyncStatus::Succeeded
            && $run->changes_pending + $run->conflicts > 0;
    }

    /** @return Collection<int, User> the active data clerks */
    private function clerks(): Collection
    {
        return User::query()
            ->whereNull('deactivated_at')
            ->whereHas('roles', static function (Builder $roles): void {
                $roles->where('name', Role::DataClerk->value);
            })
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    /**
     * The super admins and the configured addresses; not the person who
     * started the run, who hears about it in their own message.
     *
     * @return Collection<int, User|AnonymousNotifiable>
     */
    private function alertRecipients(?User $starter): Collection
    {
        /** @var Collection<int, User|AnonymousNotifiable> $recipients */
        $recipients = User::query()
            ->whereHas('roles', static function (Builder $roles): void {
                $roles->where('name', Role::SuperAdmin->value);
            })
            ->when($starter !== null, static function (Builder $users) use ($starter): void {
                $users->whereKeyNot($starter?->getKey());
            })
            ->orderBy('id')
            ->get()
            ->toBase();

        foreach ($this->settings->alertEmails as $email) {
            $recipients->push((new AnonymousNotifiable)->route('mail', $email));
        }

        return $recipients;
    }
}
