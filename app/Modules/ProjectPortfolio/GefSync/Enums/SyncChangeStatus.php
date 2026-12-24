<?php

namespace App\Modules\ProjectPortfolio\GefSync\Enums;

/** What happened to a change the sync found. */
enum SyncChangeStatus: string
{
    /** Applied to the project automatically. */
    case Applied = 'applied';

    /** Waiting in the review queue; the project is unchanged until someone decides. */
    case Pending = 'pending';

    /** GEF changed a field staff have corrected: someone chooses "accept GEF" or "keep ours". */
    case Conflict = 'conflict';

    /** Decided by staff, or replaced by a later sync; the resolution says which. */
    case Resolved = 'resolved';

    /** The statuses of the review queue's open items. */
    public const array OPEN = ['pending', 'conflict'];

    public function isOpen(): bool
    {
        return in_array($this->value, self::OPEN, true);
    }
}
