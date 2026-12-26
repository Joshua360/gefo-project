<?php

namespace App\Modules\AnalyticsIntelligence\RiskFlags;

/** What one run of the approvers' weekly summary did. */
final class RiskDigestResult
{
    public int $sent = 0;

    public int $hadItAlready = 0;

    /** Approvers who can't open the dashboard yet, such as one without two-factor. */
    public int $cannotSeeDashboard = 0;
}
