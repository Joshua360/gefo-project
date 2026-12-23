<?php

namespace App\Modules\ProjectPortfolio\GefSync\Sync;

use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeStatus;

/** Whether a change is applied or waits for someone, and why. */
final readonly class ReviewDecision
{
    public function __construct(
        public SyncChangeStatus $status,
        public ?string $note = null,
    ) {}
}
