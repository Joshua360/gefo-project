<?php

namespace App\Shared\DemoAuth\Providers;

use App\Models\User;
use App\Shared\DemoAuth\Console\CreateDemoUser;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class DemoAuthServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('gef-demo-cms', static fn (User $user): bool =>
            \App\Modules\PublicPortal\Services\Cms\CmsAccess::canEdit($user)
        );
        Gate::define('gef-cms-publish', static fn (User $user): bool =>
            \App\Modules\PublicPortal\Services\Cms\CmsAccess::canPublish($user)
        );

        RateLimiter::for('gef-demo-login', static function (Request $request): array {
            $input = $request->input('email');
            $email = is_string($input) ? strtolower(trim($input)) : '';
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(30)->by('gef-demo-ip:'.$ip),
                Limit::perMinute(5)->by(
                    'gef-demo-account:'.hash('sha256', $email.'|'.$ip)
                ),
            ];
        });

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