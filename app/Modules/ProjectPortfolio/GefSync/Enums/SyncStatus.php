<?php

namespace App\Modules\ProjectPortfolio\GefSync\Enums;

/** How a sync run ended, or that it is still running. */
enum SyncStatus: string
{
    /** Requested and waiting for a queue worker; nothing has been fetched yet. */
    case Queued = 'queued';

    case Running = 'running';

    /** GEF's files were read and the changes recorded. */
    case Succeeded = 'succeeded';

    /** GEF's files had not changed since the last successful run. */
    case UpToDate = 'up_to_date';

    /** Nothing was changed; the run's error says why. */
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Running => 'Running',
            self::Succeeded => 'Done',
            self::UpToDate => 'Already up to date',
            self::Failed => 'Failed',
        };
    }

    /** The Filament colour of the status badge. */
    public function color(): string
    {
        return match ($this) {
            self::Queued, self::UpToDate => 'gray',
            self::Running => 'info',
            self::Succeeded => 'success',
            self::Failed => 'danger',
        };
    }
}
