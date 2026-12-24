<?php

declare(strict_types=1);

namespace App\Modules\IntegratedPlatform\Providers;

use App\Modules\IntegratedPlatform\Console\CheckFrontend;
use Illuminate\Support\ServiceProvider;

final class IntegratedPlatformServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $module = dirname(__DIR__);

        $this->loadViewsFrom(
            $module.'/resources/views',
            'gef-integrated-platform'
        );

        // The members-workspace previews run on local machines only, until
        // the backend's staff screens replace them (step 5, decision 2).
        if ($this->app->environment(['local', 'testing'])) {
            $this->loadRoutesFrom(
                $module.'/routes/web.php'
            );
        }

        if (
            $this->app->runningInConsole()
            && $this->app->environment(['local', 'testing'])
        ) {
            $this->commands([CheckFrontend::class]);
        }
    }
}
