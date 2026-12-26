<?php

namespace App\Modules\AnalyticsIntelligence\RiskFlags;

/** What checking a project against one rule found. */
enum RiskOutcome: string
{
    /** The rule holds: the project is flagged. */
    case Flagged = 'flagged';

    /** The rule doesn't hold. */
    case Clear = 'clear';

    /** The project lacks something the rule needs (S8), so it is listed, not left out silently. */
    case CannotCheck = 'cannot_check';

    /** The rule doesn't apply: the project isn't under implementation. */
    case NotApplicable = 'not_applicable';
}
