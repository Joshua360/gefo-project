<?php

namespace App\Modules\ProjectPortfolio\Enums;

/** The part an agency plays in a project. */
enum AgencyRole: string
{
    /** The GEF agency accountable to the GEF, such as UNDP or the World Bank. */
    case Implementing = 'implementing';

    /** A partner that carries out the work, such as a ministry or an NGO. */
    case Executing = 'executing';
}
