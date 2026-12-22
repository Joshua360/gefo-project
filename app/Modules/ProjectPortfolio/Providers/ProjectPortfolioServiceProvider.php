<?php

namespace App\Modules\ProjectPortfolio\Providers;

use App\Modules\ProjectPortfolio\PublicData\EloquentPortfolioSummary;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicCycleCatalog;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectCatalog;
use App\Modules\ProjectPortfolio\PublicData\NoPublicDocuments;
use App\Modules\ProjectPortfolio\PublicData\NoPublicInsights;
use App\Modules\ProjectPortfolio\PublicData\NoPublishedProgress;
use App\Modules\ProjectPortfolio\PublicData\PublicDataSource;
use App\Shared\Contracts\PortfolioSummary;
use App\Shared\Contracts\PublicCycleCatalog;
use App\Shared\Contracts\PublicDocumentCatalog;
use App\Shared\Contracts\PublicInsightsService;
use App\Shared\Contracts\PublicProjectCatalog;
use App\Shared\Contracts\PublicProjectProgress;
use Illuminate\Support\ServiceProvider;

/** F01 project portfolio: gives the public pages real data where they should have it. */
final class ProjectPortfolioServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    private const array DATABASE_BINDINGS = [
        PublicProjectCatalog::class => EloquentPublicProjectCatalog::class,
        PortfolioSummary::class => EloquentPortfolioSummary::class,
        PublicCycleCatalog::class => EloquentPublicCycleCatalog::class,
        PublicProjectProgress::class => NoPublishedProgress::class,
        PublicDocumentCatalog::class => NoPublicDocuments::class,
        PublicInsightsService::class => NoPublicInsights::class,
    ];

    public function register(): void
    {
        $source = PublicDataSource::resolve(
            configured: $this->app->make('config')->get('gef_portfolio.public_data_source'),
            fixturesAvailable: $this->app->environment(['local', 'testing'])
                || (bool) $this->app->make('config')->get('gef_demo_auth.preview_mode', false),
        );

        if ($source !== PublicDataSource::Database) {
            return;
        }

        // bind(), not bindIf(): this replaces the sample data whichever
        // provider registers first.
        foreach (self::DATABASE_BINDINGS as $contract => $implementation) {
            $this->app->bind($contract, $implementation);
        }
    }
}
