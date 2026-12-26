<?php

namespace App\Modules\ProjectPortfolio\Providers;

use App\Modules\BusinessProcesses\Approvals\ApprovalKinds;
use App\Modules\BusinessProcesses\Filament\Proposals\ProposalForms;
use App\Modules\ProjectPortfolio\Corrections\ProjectCorrectionApproval;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\CorrectionForm;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\FocalAreasForm;
use App\Modules\ProjectPortfolio\FocalAreas\FocalAreasApproval;
use App\Modules\ProjectPortfolio\GefSync\Console\ReconciliationCommand;
use App\Modules\ProjectPortfolio\GefSync\Console\SyncFromGefCommand;
use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExportFetcher;
use App\Modules\ProjectPortfolio\GefSync\Database\HttpDatabaseExportFetcher;
use App\Modules\ProjectPortfolio\GefSync\Events\SyncRunFinished;
use App\Modules\ProjectPortfolio\GefSync\Feed\FeedFetcher;
use App\Modules\ProjectPortfolio\GefSync\Feed\HttpFeedFetcher;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Notifications\SendSyncRunNotifications;
use App\Modules\ProjectPortfolio\GefSync\Running\NightlySync;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Models\ProjectOverride;
use App\Modules\ProjectPortfolio\PublicData\CsvPublicProjectExport;
use App\Modules\ProjectPortfolio\PublicData\EloquentPortfolioSummary;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicCycleCatalog;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectCatalog;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectProgress;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectSearch;
use App\Modules\ProjectPortfolio\PublicData\InMemoryPublicProjectSearch;
use App\Modules\ProjectPortfolio\PublicData\NoPublicDocuments;
use App\Modules\ProjectPortfolio\PublicData\NoPublicInsights;
use App\Modules\ProjectPortfolio\PublicData\PublicDataChanges;
use App\Modules\ProjectPortfolio\PublicData\PublicDataSource;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublicationApproval;
use App\Shared\Contracts\PortfolioSummary;
use App\Shared\Contracts\PublicCycleCatalog;
use App\Shared\Contracts\PublicDocumentCatalog;
use App\Shared\Contracts\PublicInsightsService;
use App\Shared\Contracts\PublicProjectCatalog;
use App\Shared\Contracts\PublicProjectExport;
use App\Shared\Contracts\PublicProjectProgress;
use App\Shared\Contracts\PublicProjectSearch;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;

/**
 * F01 project portfolio: gives the public pages real data where they should
 * have it, says when that data changes (PublicDataChanged), and sets up the
 * GEF sync.
 */
final class ProjectPortfolioServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    private const array DATABASE_BINDINGS = [
        PublicProjectCatalog::class => EloquentPublicProjectCatalog::class,
        PublicProjectSearch::class => EloquentPublicProjectSearch::class,
        PortfolioSummary::class => EloquentPortfolioSummary::class,
        PublicCycleCatalog::class => EloquentPublicCycleCatalog::class,
        PublicProjectProgress::class => EloquentPublicProjectProgress::class,
        PublicDocumentCatalog::class => NoPublicDocuments::class,
        PublicInsightsService::class => NoPublicInsights::class,
    ];

    public function register(): void
    {
        $this->app->singleton(GefSyncSettings::class, fn (): GefSyncSettings => GefSyncSettings::fromConfig(
            (array) $this->app->make('config')->get('gef_sync', []),
        ));
        $this->app->bind(FeedFetcher::class, HttpFeedFetcher::class);
        $this->app->bind(DatabaseExportFetcher::class, HttpDatabaseExportFetcher::class);
        // Publishing a project (step 9a), correcting its GEF fields (9b) and
        // changing a published project's focal areas (10a) go through Approvals (F04).
        $this->app->tag([ProjectPublicationApproval::class, ProjectCorrectionApproval::class, FocalAreasApproval::class], ApprovalKinds::TAG);
        $this->app->tag([CorrectionForm::class, FocalAreasForm::class], ProposalForms::TAG);

        $this->registerPublicData();
    }

    public function boot(): void
    {
        $this->app->make(Dispatcher::class)->listen(SyncRunFinished::class, SendSyncRunNotifications::class);
        $this->watchPublicData();

        if ($this->app->runningInConsole()) {
            $this->commands([SyncFromGefCommand::class, ReconciliationCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $settings = $this->app->make(GefSyncSettings::class);

            // The scheduler only queues the run; a queue worker does it.
            $schedule->call(static fn (NightlySync $nightly): SyncRun => $nightly())
                ->name('gef-sync-nightly')
                ->dailyAt($settings->nightlyAt)
                ->timezone($settings->timezone);
        });
    }

    /** PublicDataChanged (J3) for changes Eloquent sees; PublicDataChanges says which call it themselves. */
    private function watchPublicData(): void
    {
        // Eloquent sends `updated` only when a column changed.
        $projectChanged = function (Project $project): void {
            $this->app->make(PublicDataChanges::class)->projectSaved($project);
        };
        Project::created($projectChanged);
        Project::updated($projectChanged);

        $correctionChanged = function (ProjectOverride $override): void {
            $this->app->make(PublicDataChanges::class)->project($override->project_id);
        };
        ProjectOverride::saved($correctionChanged);
        ProjectOverride::deleted($correctionChanged);
    }

    private function registerPublicData(): void
    {
        $source = PublicDataSource::resolve(
            configured: $this->app->make('config')->get('gef_portfolio.public_data_source'),
            fixturesAvailable: $this->app->environment(['local', 'testing'])
                || (bool) $this->app->make('config')->get('gef_demo_auth.preview_mode', false),
        );

        // The export asks PublicProjectSearch, so it works on either source.
        $this->app->bind(PublicProjectExport::class, CsvPublicProjectExport::class);

        if ($source !== PublicDataSource::Database) {
            // Search whatever sample catalogue the public portal binds.
            $this->app->bind(PublicProjectSearch::class, InMemoryPublicProjectSearch::class);

            return;
        }

        // bind(), not bindIf(): this replaces the sample data whichever
        // provider registers first.
        foreach (self::DATABASE_BINDINGS as $contract => $implementation) {
            $this->app->bind($contract, $implementation);
        }
    }
}
