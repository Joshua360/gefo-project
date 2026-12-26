<?php

namespace App\Modules\AnalyticsIntelligence\Console;

use App\Modules\AnalyticsIntelligence\RiskFlags\RiskFlagUpdater;
use Illuminate\Console\Command;

/**
 * Checks every project against the risk rules (step 10c). The scheduler runs
 * it every night, which catches what time alone changes: a project passing
 * mid-term, or a milestone's date going by. Running it again changes nothing.
 */
final class RecalculateRiskFlagsCommand extends Command
{
    protected $signature = 'gef:risk-flags';

    protected $description = 'Check every project against the risk rules, raising and clearing flags';

    public function handle(RiskFlagUpdater $updater): int
    {
        $result = $updater->recalculate();

        $this->info("Checked {$result->projects} project(s): {$result->raised} flag(s) raised, {$result->cleared} cleared, {$result->stillOpen} still open.");

        return self::SUCCESS;
    }
}
