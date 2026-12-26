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

    /** GEF's project database at www.thegef.org, which serves the export (D21). */
    case GefWebsite = 'gef_website';

    public function label(): string
    {
        return match ($this) {
            self::Gef => "GEF's host",
            self::IatiCopy => "IATI's cached copy",
            self::Upload => 'the uploaded file',
            self::GefWebsite => 'gef.org',
        };
    }
}
