<?php

namespace App\Modules\AnalyticsIntelligence\RiskFlags;

/** What one recalculation of the risk flags did. */
final class RecalculationResult
{
    public int $projects = 0;

    public int $raised = 0;

    public int $cleared = 0;

    /** Flags that were open and still are. */
    public int $stillOpen = 0;
}
