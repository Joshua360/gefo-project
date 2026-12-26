<?php

namespace App\Modules\AnalyticsIntelligence\Providers;

use App\Modules\AnalyticsIntelligence\Console\RecalculateRiskFlagsCommand;
use App\Modules\AnalyticsIntelligence\Console\SendRiskDigestCommand;
use App\Modules\AnalyticsIntelligence\Listeners\RecheckRiskFlagsAfterSync;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskFlagWatcher;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskRule;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskRules;
use App\Modules\AnalyticsIntelligence\RiskFlags\Rules\DelayedMilestonesRule;
use App\Modules\AnalyticsIntelligence\RiskFlags\Rules\LowDisbursementRule;
use App\Modules\AnalyticsIntelligence\RiskFlags\Rules\PoorPirRatingsRule;
use App\Modules\MonitoringEvaluation\Models\Milestone;
use App\Modules\MonitoringEvaluation\Models\PirRating;
use App\Modules\MonitoringEvaluation\Models\ReportedDisbursement;
use App\Modules\ProjectPortfolio\GefSync\Events\SyncRunFinished;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * F05, the dashboard (step 10). The risk rules are tagged with
 * RiskRule::TAG, so a later one, such as step 8's overdue reports, joins
 * here without changing the others. A project's flags are checked again
 * when its data changes, after each GEF sync, and every night; approvers
 * get a summary each Monday.
 */
final class AnalyticsIntelligenceServiceProvider extends ServiceProvider
{
    /** The columns of a project the rules read. */
    private const array CHECKED_COLUMNS = ['gef_stage', 'gef_start_date', 'gef_end_date', 'gef_grant_usd'];

    public function register(): void
    {
        $this->app->tag([LowDisbursementRule::class, DelayedMilestonesRule::class, PoorPirRatingsRule::class], RiskRule::TAG);
        $this->app->singleton(
            RiskRules::class,
            static fn (Application $app): RiskRules => new RiskRules($app->tagged(RiskRule::TAG)),
        );
        $this->app->singleton(RiskFlagWatcher::class);
    }

    public function boot(): void
    {
        $this->watchProjectData();
        $this->app->make(Dispatcher::class)->listen(SyncRunFinished::class, RecheckRiskFlagsAfterSync::class);

        if ($this->app->runningInConsole()) {
            $this->commands([RecalculateRiskFlagsCommand::class, SendRiskDigestCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $timezone = (string) $this->app->make(Repository::class)->get('gef_staff.display_timezone', 'Africa/Nairobi');

            // After the nightly GEF sync (gef_sync.nightly_at, 02:00 by default),
            // so it also catches what time alone changes, such as a date passing.
            $schedule->command(RecalculateRiskFlagsCommand::class)->dailyAt('03:00')->timezone($timezone);
            $schedule->command(SendRiskDigestCommand::class)->weeklyOn(1, '07:00')->timezone($timezone);
        });
    }

    /** Eloquent sends these events for every change the tracking screens and the sync make to these rows. */
    private function watchProjectData(): void
    {
        $changed = function (Milestone|PirRating|ReportedDisbursement $row): void {
            $this->app->make(RiskFlagWatcher::class)->projectChanged((int) $row->project_id);
        };

        foreach ([Milestone::class, PirRating::class, ReportedDisbursement::class] as $model) {
            $model::saved($changed);
            $model::deleted($changed);
        }

        Project::created(function (Project $project): void {
            $this->app->make(RiskFlagWatcher::class)->projectChanged((int) $project->getKey());
        });
        Project::updated(function (Project $project): void {
            if ($project->wasChanged(self::CHECKED_COLUMNS)) {
                $this->app->make(RiskFlagWatcher::class)->projectChanged((int) $project->getKey());
            }
        });
    }
}
