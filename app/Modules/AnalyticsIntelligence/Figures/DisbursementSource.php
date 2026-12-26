<?php

namespace App\Modules\AnalyticsIntelligence\Figures;

/** Where a project's disbursed figure comes from (step 10, S4). */
enum DisbursementSource: string
{
    /** The latest total the agency reports, as staff recorded it (D16). */
    case Agency = 'agency';

    /** The sum of the payments GEF's files list. */
    case Gef = 'gef';

    /** Neither: no figure from the agency, and no payment in GEF's files. */
    case None = 'none';
}
