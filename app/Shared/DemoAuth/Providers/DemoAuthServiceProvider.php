<?php

namespace App\Shared\DemoAuth\Providers;

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Permission;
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
        // The demo administrators in GEF_DEMO_CMS_ADMINS, and staff whose
        // role lets them publish news and pages (F07).
        Gate::define('gef-demo-cms', static function (User $user): bool {
            return in_array(
                strtolower(trim($user->email)),
                config('gef_demo_auth.cms_admin_emails', []),
                true,
            ) || $user->checkPermissionTo(Permission::CmsPublish->value);
        });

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