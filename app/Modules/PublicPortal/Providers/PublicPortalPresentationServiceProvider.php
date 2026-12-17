<?php

namespace App\Modules\PublicPortal\Providers;

use App\Modules\PublicPortal\Console\CheckPresentationReadiness;
use Illuminate\Support\ServiceProvider;

final class PublicPortalPresentationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $module = dirname(__DIR__);

        $this->loadViewsFrom(
            $module.'/resources/views/presentation',
            'gef-portal-preview'
        );

        $this->loadRoutesFrom(
            $module.'/routes/presentation.php'
        );

        if (
            $this->app->runningInConsole()
            && $this->app->environment(['local', 'testing'])
        ) {
            $this->commands([CheckPresentationReadiness::class]);
        }
    }
}
