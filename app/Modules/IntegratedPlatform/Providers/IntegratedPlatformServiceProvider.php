<?php

declare(strict_types=1);

namespace App\Modules\IntegratedPlatform\Providers;

use App\Modules\IntegratedPlatform\Console\CheckFrontend;
use Illuminate\Support\ServiceProvider;

final class IntegratedPlatformServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // The existing project uses local/testing-only demonstration auth.
        // Never expose the frontend prototype to production until F07 is integrated.
        if (! $this->app->environment(['local', 'testing'])) {
            return;
        }

        $module = dirname(__DIR__);
        $this->loadViewsFrom($module.'/resources/views', 'gef-integrated-platform');
        $this->loadRoutesFrom($module.'/routes/web.php');

        if ($this->app->runningInConsole()) {
            $this->commands([CheckFrontend::class]);
        }
    }
}
