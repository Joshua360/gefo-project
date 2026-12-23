<?php

namespace App\Modules\PublicPortal\Providers;

use Illuminate\Support\ServiceProvider;
use App\Modules\PublicPortal\Services\FixturePublicData;
use App\Shared\Contracts\PortfolioSummary;
use App\Shared\Contracts\PublicCycleCatalog;
use App\Shared\Contracts\PublicDocumentCatalog;
use App\Shared\Contracts\PublicInsightsService;
use App\Shared\Contracts\PublicProjectProgress;

final class PublicPortalDemoDataServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (
            ! $this->app->environment(['local', 'testing'])
            && ! config('gef_demo_auth.preview_mode', false)
        ) {
            return;
        }

        $this->app->bindIf(
            PortfolioSummary::class,
            FixturePublicData::class
        );

        $this->app->bindIf(
            PublicProjectProgress::class,
            FixturePublicData::class
        );

        $this->app->bindIf(
            PublicDocumentCatalog::class,
            FixturePublicData::class
        );

        $this->app->bindIf(
            PublicInsightsService::class,
            FixturePublicData::class
        );

        $this->app->bindIf(
            PublicCycleCatalog::class,
            FixturePublicData::class
        );
    }
}
