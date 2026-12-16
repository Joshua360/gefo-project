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
        // Local presentation scaffold, never the production identity provider.
        if (! $this->app->environment(['local', 'testing'])) {
            return;
        }

        Gate::define('gef-demo-cms', static function (User $user): bool {
            return in_array(
                strtolower(trim($user->email)),
                config('gef_demo_auth.cms_admin_emails', []),
                true,
            );
        });

        RateLimiter::for('gef-demo-login', static function (Request $request): array {
            $input = $request->input('email');
            $email = is_string($input) ? strtolower(trim($input)) : '';
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(30)->by('gef-demo-ip:'.$ip),
                Limit::perMinute(5)->by('gef-demo-account:'.hash('sha256', $email.'|'.$ip)),
            ];
        });

        $path = dirname(__DIR__);
        $this->loadViewsFrom($path.'/resources/views', 'gef-demo-auth');
        $this->loadRoutesFrom($path.'/routes/web.php');

        if ($this->app->runningInConsole()) {
            $this->commands([CreateDemoUser::class]);
        }
    }
}
