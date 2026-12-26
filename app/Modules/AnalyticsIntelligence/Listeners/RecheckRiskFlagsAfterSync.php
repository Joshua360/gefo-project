<?php

namespace App\Modules\AnalyticsIntelligence\Listeners;

use App\Modules\AnalyticsIntelligence\RiskFlags\RiskFlagUpdater;
use App\Modules\ProjectPortfolio\GefSync\Events\SyncRunFinished;
use Throwable;

/**
 * After each GEF sync, checks every project again (step 10c): a sync can
 * change a project's stage, dates, grant and GEF's payments. A failed check
 * is reported, never thrown, so it can't spoil the sync; the nightly check
 * catches up.
 */
final readonly class RecheckRiskFlagsAfterSync
{
    public function __construct(private RiskFlagUpdater $updater) {}

    public function handle(SyncRunFinished $event): void
    {
        try {
            $this->updater->recalculate();
        } catch (Throwable $failure) {
            report($failure);
        }
    }
}
