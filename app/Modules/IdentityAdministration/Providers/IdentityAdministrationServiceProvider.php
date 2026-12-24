<?php

namespace App\Modules\IdentityAdministration\Providers;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\ActivityLogAuditTrail;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\IdentityAdministration\Console\CreateSuperAdminCommand;
use App\Modules\IdentityAdministration\Http\Middleware\EnsureStaffIsActive;
use App\Modules\IdentityAdministration\Http\Middleware\EnsureTwoFactorIsSetUp;
use App\Modules\IdentityAdministration\Http\Middleware\SignOutIdleStaff;
use App\Modules\IdentityAdministration\Listeners\RecordAuthenticationEvents;
use App\Modules\IdentityAdministration\Listeners\ThrottleStaffLogins;
use App\Modules\IdentityAdministration\Observers\RecordTwoFactorChanges;
use App\Modules\IdentityAdministration\Passwords\StaffPasswordRules;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\NotPwnedVerifier;
use Illuminate\Validation\Rules\Password;

/**
 * F07, step 5: staff sign-in, two-factor, the audit log and the first super
 * admin. The admin panel's side is in App\Providers\Filament\AdminPanelProvider.
 */
final class IdentityAdministrationServiceProvider extends ServiceProvider
{
    /** Route middleware for signed-in pages outside the admin panel, after `auth:web`. */
    public const string STAFF_MIDDLEWARE = 'gef.staff';

    /** How long the breached-password check waits for Have I Been Pwned. */
    private const int BREACH_CHECK_TIMEOUT_SECONDS = 5;

    public function register(): void
    {
        $this->app->singleton(AuditTrail::class, ActivityLogAuditTrail::class);

        // Laravel's default waits 30 seconds. If the service can't be reached
        // the password is accepted, as the step 5 proposal says.
        $this->app->bind(UncompromisedVerifier::class, fn (): NotPwnedVerifier => new NotPwnedVerifier(
            $this->app->make(HttpFactory::class),
            self::BREACH_CHECK_TIMEOUT_SECONDS,
        ));
    }

    public function boot(): void
    {
        Password::defaults(static fn (): Password => StaffPasswordRules::make());

        $events = $this->app->make(Dispatcher::class);
        $events->subscribe(RecordAuthenticationEvents::class);
        $events->subscribe(ThrottleStaffLogins::class);
        User::observe(RecordTwoFactorChanges::class);

        // Laravel runs authentication before other route middleware. These
        // two must run first, so a deactivated or idle person is signed out
        // and told why, not just refused by Filament.
        $kernel = $this->app->make(HttpKernel::class);
        $kernel->addToMiddlewarePriorityBefore(AuthenticatesRequests::class, EnsureStaffIsActive::class);
        $kernel->addToMiddlewarePriorityBefore(AuthenticatesRequests::class, SignOutIdleStaff::class);

        $this->app->make(Router::class)->middlewareGroup(self::STAFF_MIDDLEWARE, [
            AuthenticateSession::class,
            EnsureStaffIsActive::class,
            SignOutIdleStaff::class,
            EnsureTwoFactorIsSetUp::class,
        ]);

        if ($this->app->runningInConsole()) {
            $this->commands([CreateSuperAdminCommand::class]);
        }
    }
}
