<?php

namespace App\Modules\ProjectPortfolio\GefSync\Running;

use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use Illuminate\Contracts\Bus\Dispatcher;

/**
 * The scheduler calls this every night. It queues the run for a worker, and
 * first closes the runs that ended without finishing, so a stopped worker
 * still raises an alert even though it runs no sync.
 */
final readonly class NightlySync
{
    public function __construct(
        private SyncRuns $runs,
        private SyncLock $lock,
        private GefSyncSettings $settings,
        private Dispatcher $bus,
    ) {}

    public function __invoke(): SyncRun
    {
        if ($this->lock->acquire()) {
            try {
                $this->runs->closeAbandoned();
            } finally {
                $this->lock->release();
            }
        }

        $run = $this->runs->queue(SyncTrigger::Schedule, reason: 'Nightly run');
        $this->bus->dispatch(new RunGefSync($run->id, $this->settings->jobTimeoutSeconds));

        return $run;
    }
}
