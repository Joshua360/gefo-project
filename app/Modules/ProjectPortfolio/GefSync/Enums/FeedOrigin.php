<?php

namespace App\Modules\ProjectPortfolio\GefSync\Enums;

/** Where a run got one of GEF's files from. */
enum FeedOrigin: string
{
    /** GEF's own host. */
    case Gef = 'gef';

    /** IATI's cached copy of the same file, used when GEF's host fails. */
    case IatiCopy = 'iati_copy';

    /** A file an approver uploaded. */
    case Upload = 'upload';

    public function label(): string
    {
        return match ($this) {
            self::Gef => "GEF's host",
            self::IatiCopy => "IATI's cached copy",
            self::Upload => 'the uploaded file',
        };
    }
}
