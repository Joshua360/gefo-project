<?php

namespace App\Modules\ProjectPortfolio\GefSync\Running;

use App\Models\User;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\Events\SyncRunFinished;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncUpload;
use App\Modules\ProjectPortfolio\GefSync\Uploads\UploadedFeeds;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Records runs when they are requested, and closes runs whose process ended
 * without finishing them. It checks no permissions: SyncRequests does that
 * for staff.
 */
final readonly class SyncRuns
{
    /** A queued run that hasn't started after this long never will: no queue worker took it. */
    public const int QUEUED_RUN_ABANDONED_AFTER_MINUTES = 60;

    public function __construct(
        private Dispatcher $events,
        private GefSyncSettings $settings,
    ) {}

    /**
     * The newest run that is waiting for a worker or going, if any. Runs that
     * have been waiting or going for longer than a run can take are left
     * out: their process is gone, and the next run closes them.
     */
    public function active(): ?SyncRun
    {
        return SyncRun::query()
            ->where(function (Builder $query): void {
                $query
                    ->where(static function (Builder $queued): void {
                        $queued->where('status', SyncStatus::Queued->value)
                            ->where('created_at', '>=', now()->subMinutes(self::QUEUED_RUN_ABANDONED_AFTER_MINUTES));
                    })
                    ->orWhere(function (Builder $running): void {
                        $running->where('status', SyncStatus::Running->value)
                            ->where('started_at', '>=', now()->subSeconds($this->settings->jobTimeoutSeconds));
                    });
            })
            ->latest('id')
            ->first();
    }

    /** @throws InvalidArgumentException when the reason is too long, or the files don't match the trigger */
    public function queue(SyncTrigger $trigger, ?User $startedBy = null, ?string $reason = null, ?UploadedFeeds $uploads = null): SyncRun
    {
        $reason = $reason === null ? null : trim($reason);
        $reason = $reason === '' ? null : $reason;

        if ($reason !== null && mb_strlen($reason) > SyncRun::MAX_REASON_LENGTH) {
            throw new InvalidArgumentException('The reason must be at most '.SyncRun::MAX_REASON_LENGTH.' characters.');
        }

        if (($trigger === SyncTrigger::Upload) !== ($uploads !== null)) {
            throw new InvalidArgumentException('Uploaded files come with an upload run, and only with one.');
        }

        if ($trigger === SyncTrigger::Upload && $reason === null) {
            throw new InvalidArgumentException('Say why the files are uploaded: the reason is kept with the run.');
        }

        return DB::transaction(static function () use ($trigger, $startedBy, $reason, $uploads): SyncRun {
            $run = new SyncRun;
            $run->forceFill([
                'trigger' => $trigger,
                'status' => SyncStatus::Queued,
                'started_by' => $startedBy?->getKey(),
                'reason' => $reason,
            ])->save();

            foreach ($uploads->files ?? [] as $feed => $file) {
                $upload = new SyncUpload;
                $upload->forceFill([
                    'sync_run_id' => $run->id,
                    'feed' => $feed,
                    'file_name' => $file->name,
                    'sha256' => hash('sha256', $file->contents),
                    'bytes' => strlen($file->contents),
                    'content' => $file->contents,
                ])->save();
            }

            return $run;
        });
    }

    /**
     * Marks as failed the runs whose process ended without finishing them, for
     * example when the server restarted, and the queued runs no worker took.
     * Call it only while holding the SyncLock: then no other run is going.
     */
    public function closeAbandoned(?SyncRun $current = null): void
    {
        $abandoned = SyncRun::query()
            ->when($current !== null, static function (Builder $query) use ($current): void {
                $query->whereKeyNot($current?->getKey());
            })
            ->where(static function (Builder $query): void {
                $query->where('status', SyncStatus::Running->value)
                    ->orWhere(static function (Builder $query): void {
                        $query->where('status', SyncStatus::Queued->value)
                            ->where('created_at', '<', now()->subMinutes(self::QUEUED_RUN_ABANDONED_AFTER_MINUTES));
                    });
            })
            ->orderBy('id')
            ->get();

        foreach ($abandoned as $run) {
            $run->forceFill([
                'error' => $run->status === SyncStatus::Running
                    ? 'The run stopped before it finished: its process ended, for example because the server restarted or the run took too long. No project was changed.'
                    : 'The run was queued but never started. Check that the queue worker is running.',
                'status' => SyncStatus::Failed,
                'finished_at' => now(),
                'projects_created' => 0,
                'changes_applied' => 0,
                'changes_pending' => 0,
                'conflicts' => 0,
            ])->save();

            $this->events->dispatch(new SyncRunFinished($run));
        }
    }
}
