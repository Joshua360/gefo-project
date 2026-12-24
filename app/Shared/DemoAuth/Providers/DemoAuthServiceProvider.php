<?php

namespace App\Shared\DemoAuth\Providers;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\StaffAccess;
use App\Shared\DemoAuth\Console\CreateDemoUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class DemoAuthServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Who may manage the CMS (step 5, decision 3): an active staff member
        // with two-factor set up who may publish news and pages. On local
        // machines, the demo administrators in GEF_DEMO_CMS_ADMINS too.
        Gate::define('gef-demo-cms', static fn (User $user): bool => app(StaffAccess::class)->canManageCms($user));

        $path = dirname(__DIR__);

        $this->loadViewsFrom(
            $path.'/resources/views',
            'gef-demo-auth'
        );

        $this->loadRoutesFrom($path.'/routes/web.php');

        // Keep demo-account creation limited to development.
        if (
            $this->app->runningInConsole()
            && $this->app->environment(['local', 'testing'])
        ) {
            $this->commands([CreateDemoUser::class]);
        }
    }
}