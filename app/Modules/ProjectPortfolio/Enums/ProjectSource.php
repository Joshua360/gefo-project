<?php

namespace App\Modules\ProjectPortfolio\Enums;

/** Where a project record came from. */
enum ProjectSource: string
{
    /** Imported from the GEF's IATI feed by the sync. */
    case Iati = 'iati';

    /** Entered by OFP staff because the GEF feed doesn't have it (yet). */
    case Manual = 'manual';
}
