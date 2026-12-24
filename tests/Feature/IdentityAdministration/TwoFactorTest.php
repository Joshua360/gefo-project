<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Access\TwoFactorRequirement;
use App\Modules\IdentityAdministration\Providers\IdentityAdministrationServiceProvider;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate as FilamentAuthenticate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Laravel\Horizon\Http\Middleware\Authenticate as HorizonAuthenticate;
use Spatie\Activitylog\Models\Activity;

/*
| Two-factor (ST1, ASVS L2): required on every signed-in page, an authenticator
| app with 8 recovery codes, stored encrypted, every change audited.
*/

uses(RefreshDatabase::class);

it('uses an authenticator app with recovery codes and a one-minute window', function () {
    $panel = Filament::getPanel('admin');
    $app = $panel->getMultiFactorAuthenticationProviders()['app'];

    expect($app)->toBeInstanceOf(AppAuthentication::class)
        ->and($app->isRecoverable())->toBeTrue()
        ->and($app->getRecoveryCodeCount())->toBe(8)
        // Two 30-second steps either side of the phone's clock.
        ->and($app->getCodeWindow())->toBe(2)
        ->and($panel->isMultiFactorAuthenticationRequired())->toBeTrue();
});

it('is required everywhere except on a local machine that opts out', function (string $env, bool $optOut, bool $required) {
    config(['gef_staff.local_skip_two_factor' => $optOut]);
    $previous = app()->environment();
    app()->instance('env', $env);

    try {
        expect(app(TwoFactorRequirement::class)->isRequired())->toBe($required);
    } finally {
        app()->instance('env', $previous);
    }
})->with([
    'local, opted out' => ['local', true, false],
    'local' => ['local', false, true],
    'production, "opted out"' => ['production', true, true],
    'staging, "opted out"' => ['staging', true, true],
    'testing, "opted out"' => ['testing', true, true],
]);

it('leaves no signed-in page reachable without two-factor', function () {
    // Pages that must open before two-factor exists: setting it up, and leaving.
    $allowed = [
        'filament.admin.auth.multi-factor-authentication.set-up-required',
        'filament.admin.auth.logout',
        'logout',
    ];

    $signedIn = collect(Route::getRoutes()->getRoutes())
        ->filter(function (RoutingRoute $route): bool {
            $middleware = $route->gatherMiddleware();

            return collect($middleware)->contains(fn ($m) => is_string($m) && (str_starts_with($m, 'auth') || $m === FilamentAuthenticate::class || $m === HorizonAuthenticate::class));
        });

    // The sweep must see the signed-in pages, or it proves nothing.
    expect($signedIn->map(fn (RoutingRoute $route): string => $route->uri())->all())
        ->toContain('admin', 'admin/profile', 'admin/cms-activity', 'platform', 'members', 'horizon/{view?}');

    $unprotected = $signedIn
        ->reject(fn (RoutingRoute $route): bool => in_array($route->getName(), $allowed, true))
        ->reject(function (RoutingRoute $route): bool {
            $middleware = $route->gatherMiddleware();

            return in_array(EnsureMultiFactorAuthenticationIsEnabled::class, $middleware, true)
                || in_array(IdentityAdministrationServiceProvider::STAFF_MIDDLEWARE, $middleware, true)
                // These gates check two-factor themselves (StaffAccess).
                || in_array('can:gef-demo-cms', $middleware, true)
                || in_array(HorizonAuthenticate::class, $middleware, true);
        })
        ->map(fn (RoutingRoute $route): string => implode('|', $route->methods()).' '.$route->uri())
        ->values()
        ->all();

    expect($unprotected)->toBe([]);
});

it('stores the secret encrypted and the recovery codes hashed, and never shows them', function () {
    $user = User::factory()->withTwoFactor()->create();
    $secret = (string) $user->getAppAuthenticationSecret();
    $raw = DB::table('users')->where('id', $user->id)->first(['app_authentication_secret', 'app_authentication_recovery_codes']);

    expect($raw->app_authentication_secret)->not->toContain($secret)
        ->and(decrypt($raw->app_authentication_secret, unserialize: false))->toBe($secret)
        ->and($raw->app_authentication_recovery_codes)->not->toContain('test-recovery-1')
        ->and(Hash::check('test-recovery-1', $user->getAppAuthenticationRecoveryCodes()[0]))->toBeTrue()
        ->and($user->toArray())->not->toHaveKeys(['app_authentication_secret', 'app_authentication_recovery_codes', 'password'])
        ->and($user->toJson())->not->toContain($secret);
});

it('records setting up, using, regenerating and removing two-factor', function () {
    $user = User::factory()->create();
    $codes = fn (int $count): array => array_map(fn (int $i): string => Hash::make("code-{$i}"), range(1, $count));

    // In the order Filament's screens save them.
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $user->saveAppAuthenticationRecoveryCodes($codes(8));
    $user->saveAppAuthenticationRecoveryCodes(array_slice((array) $user->getAppAuthenticationRecoveryCodes(), 1));
    $user->saveAppAuthenticationRecoveryCodes($codes(8));
    $user->saveAppAuthenticationSecret(null);
    $user->saveAppAuthenticationRecoveryCodes(null);

    $entries = Activity::query()->where('subject_id', $user->id)->orderBy('id')->get();

    expect($entries->pluck('event')->all())->toBe(['two_factor_set_up', 'recovery_code_used', 'recovery_codes_regenerated', 'two_factor_removed'])
        ->and($entries[1]->getProperty('recovery_codes_left'))->toBe(7);
});
