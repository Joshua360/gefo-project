<?php

namespace App\Modules\AnalyticsIntelligence\RiskFlags;

/**
 * One rule that flags a project at risk (step 10c). Each rule is its own
 * class, tagged with TAG in a service provider, so a new one, such as step
 * 8's overdue reports, joins without changing the others. A rule only
 * reads; RiskFlagUpdater keeps the flags.
 */
interface RiskRule
{
    public const string TAG = 'gef.risk-rules';

    /** Stored with each flag, so never changed once used: lowercase letters and underscores. */
    public function key(): string;

    /** What the flag is called on screens and in emails. */
    public function label(): string;

    /**
     * Checks a project under implementation.
     *
     * @param  string  $today  the date in Nairobi, "2026-12-26"
     */
    public function check(RiskSubject $project, string $today): RiskCheck;
}
