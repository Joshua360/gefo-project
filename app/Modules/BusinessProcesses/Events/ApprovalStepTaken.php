<?php

namespace App\Modules\BusinessProcesses\Events;

use App\Modules\BusinessProcesses\Enums\ApprovalStep;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Someone took a step on an Approvals item. Sent once the step is saved, so
 * whatever listens never sees a step that was refused or undone.
 */
final readonly class ApprovalStepTaken implements ShouldDispatchAfterCommit
{
    /** @param  string|null  $text  the reason or note given with the step */
    public function __construct(
        public int $itemId,
        public ApprovalStep $step,
        public int $userId,
        public ?string $text,
    ) {}
}
