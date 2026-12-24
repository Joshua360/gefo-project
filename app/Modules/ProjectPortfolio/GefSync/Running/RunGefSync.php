<?php

namespace App\Modules\ProjectPortfolio\GefSync\Running;

use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Does a queued sync run on a queue worker, never in a web request. It is
 * not retried: the run is recorded either way, and the next run tries again.
 *
 * It is queued only once the transaction that recorded the run commits, such
 * as the one around every action in the admin panel. Queued sooner, a worker
 * could look for the run before it exists, skip it, and leave it waiting.
 */
final class RunGefSync implements ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    public function __construct(
        public readonly int $syncRunId,
        /** Seconds before the worker stops the job: gef_sync.job_timeout_seconds. */
        public int $timeout,
    ) {}

    public function handle(GefSync $sync): void
    {
        $run = SyncRun::query()->find($this->syncRunId);

        // Closed as abandoned while it waited in the queue.
        if ($run === null || $run->status !== SyncStatus::Queued) {
            return;
        }

        $sync->execute($run);
    }
}
