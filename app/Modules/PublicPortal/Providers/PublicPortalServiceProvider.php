<?php

namespace App\Modules\PublicPortal\Providers;

use Illuminate\Support\ServiceProvider;
use App\Shared\Contracts\PublicProjectCatalog;
use App\Modules\PublicPortal\Services\FixturePublicProjectCatalog;

class PublicPortalServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if ($this->app->environment(['local', 'testing'])) {
            $this->app->bindIf(
                PublicProjectCatalog::class,
                FixturePublicProjectCatalog::class
            );
        }
    }

    public function boot(): void
    {
        $modulePath = dirname(__DIR__);

        $this->loadRoutesFrom(
            $modulePath . '/routes/web.php'
        );

        $this->loadViewsFrom(
            $modulePath . '/resources/views',
            'public-portal'
        );
    }
}
