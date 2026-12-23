<?php

namespace App\Modules\ProjectPortfolio\GefSync\Events;

use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;

/** A sync run ended: it succeeded, found nothing new, or failed. */
final readonly class SyncRunFinished
{
    public function __construct(public SyncRun $run) {}
}
