<?php

namespace App\Modules\ProjectPortfolio\GefSync\Enums;

/** What started a sync run. */
enum SyncTrigger: string
{
    /** Someone ran `php artisan gef:sync`. */
    case Console = 'console';

    /** The nightly schedule. */
    case Schedule = 'schedule';

    /** A clerk or approver pressed "Fetch latest from GEF". */
    case Manual = 'manual';

    /** An approver or super admin uploaded a file because GEF's host was down. */
    case Upload = 'upload';

    public function label(): string
    {
        return match ($this) {
            self::Console => 'Server console',
            self::Schedule => 'Nightly schedule',
            self::Manual => 'Fetch latest from GEF',
            self::Upload => 'Manual upload',
        };
    }
}
