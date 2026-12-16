<?php

namespace App\Modules\PublicPortal\Providers;

use App\Modules\PublicPortal\Console\CheckPresentationReadiness;
use Illuminate\Support\ServiceProvider;

final class PublicPortalPresentationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->environment(['local', 'testing'])) {
            return;
        }

        $module = dirname(__DIR__);
        $this->loadViewsFrom($module.'/resources/views/presentation', 'gef-portal-preview');
        $this->loadRoutesFrom($module.'/routes/presentation.php');

        if ($this->app->runningInConsole()) {
            $this->commands([CheckPresentationReadiness::class]);
        }
    }
}
