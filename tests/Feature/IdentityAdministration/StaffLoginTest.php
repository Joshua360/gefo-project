<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Access\StaffSessions;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\IdentityAdministration\Filament\Pages\Auth\StaffLogin;
use Database\Factories\UserFactory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Activitylog\Models\Activity;

/*
| The one staff login (step 5, decision 1): Filament's login at /admin/login,
| with two-factor, no "remember me", and a limit per account (ST1, ST2).
*/

uses(RefreshDatabase::class);

const STAFF_PASSWORD = 'correct horse battery staple';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel('admin');
});

function staffWithPassword(Role $role = Role::DataClerk, bool $twoFactor = true, array $attributes = []): User
{
    $factory = User::factory();
    $user = ($twoFactor ? $factory->withTwoFactor() : $factory)
        ->create(['password' => Hash::make(STAFF_PASSWORD), ...$attributes]);
    $user->assignRole($role->value);

    return $user;
}

function currentCode(User $user): string
{
    return app(Google2FA::class)->getCurrentOtp((string) $user->getAppAuthenticationSecret());
}

function attemptLogin(string $email, string $password = STAFF_PASSWORD): Testable
{
    return Livewire::test(StaffLogin::class)
        ->fillForm(['email' => $email, 'password' => $password])
        ->call('authenticate');
}

function failureMessageOf(Testable $login): string
{
    return (string) collect($login->errors()->get('data.email'))->first();
}

it('signs staff in with their password and then an authenticator code', function () {
    $user = staffWithPassword();

    $login = attemptLogin($user->email)->assertHasNoErrors();
    $this->assertGuest('web');

    $login->set('data.multiFactor.app.code', currentCode($user))
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertRedirect(Filament::getUrl());

    $this->assertAuthenticatedAs($user, 'web');
    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('refuses a wrong authenticator code', function () {
    $user = staffWithPassword();

    attemptLogin($user->email)
        ->set('data.multiFactor.app.code', '000000')
        ->call('authenticate')
        ->assertHasErrors();

    $this->assertGuest('web');
});

it('signs staff in with a recovery code once, never twice', function () {
    $user = staffWithPassword();
    $code = UserFactory::RECOVERY_CODES[0];

    attemptLogin($user->email)
        ->set('data.multiFactor.app.useRecoveryCode', true)
        ->set('data.multiFactor.app.recoveryCode', $code)
        ->call('authenticate')
        ->assertHasNoErrors();

    $this->assertAuthenticatedAs($user, 'web');
    expect($user->fresh()->getAppAuthenticationRecoveryCodes())->toHaveCount(7);

    auth('web')->logout();

    attemptLogin($user->email)
        ->set('data.multiFactor.app.useRecoveryCode', true)
        ->set('data.multiFactor.app.recoveryCode', $code)
        ->call('authenticate')
        ->assertHasErrors();

    $this->assertGuest('web');
});

it('compares emails in lower case', function () {
    $user = staffWithPassword(attributes: ['email' => 'clerk@example.test']);

    attemptLogin('Clerk@Example.TEST')
        ->set('data.multiFactor.app.code', currentCode($user))
        ->call('authenticate')
        ->assertHasNoErrors();

    $this->assertAuthenticatedAs($user, 'web');
});

it('gives the same answer for a wrong password, an unknown email and an account that cannot sign in', function () {
    $known = staffWithPassword();
    $noRole = User::factory()->withTwoFactor()->create(['password' => Hash::make(STAFF_PASSWORD)]);
    $deactivated = staffWithPassword(attributes: ['deactivated_at' => now()]);
    $invited = User::factory()->invited()->withTwoFactor()->create();
    $invited->assignRole(Role::DataClerk->value);

    $messages = collect([
        attemptLogin($known->email, 'not the password'),
        attemptLogin('nobody@example.test'),
        attemptLogin($noRole->email),
        attemptLogin($deactivated->email),
        attemptLogin($invited->email),
    ])->map(fn ($login) => failureMessageOf($login));

    expect($messages->unique()->values()->all())->toBe([__('filament-panels::auth/pages/login.messages.failed')]);
    $this->assertGuest('web');
});

it('has no "remember me" box', function () {
    $this->get('/admin/login')->assertOk()->assertDontSee('Remember me');

    Livewire::test(StaffLogin::class)->assertFormFieldDoesNotExist('remember');
});

it('lets someone without two-factor sign in only to set it up', function () {
    $user = staffWithPassword(twoFactor: false);

    attemptLogin($user->email)->assertHasNoErrors();
    $this->assertAuthenticatedAs($user, 'web');

    $setUp = Filament::getPanel('admin')->getSetUpRequiredMultiFactorAuthenticationUrl();
    $this->get('/admin')->assertRedirect($setUp);
    $this->get($setUp)->assertOk();
});

it('pauses sign-in for an account after 10 failures in 15 minutes, from any address', function () {
    $user = staffWithPassword();

    // Filament allows 5 tries a minute from one address; the account limit
    // counts across minutes and addresses.
    foreach (range(1, 10) as $try) {
        attemptLogin($user->email, "wrong {$try}");

        if ($try === 5) {
            $this->travel(61)->seconds();
        }
    }

    $this->travel(61)->seconds();
    $paused = attemptLogin($user->email)->assertNotified('Too many login attempts');
    expect($paused->get('userUndertakingMultiFactorAuthentication'))->toBeNull();
    $this->assertGuest('web');

    $this->travel(15)->minutes();
    attemptLogin($user->email)
        ->set('data.multiFactor.app.code', currentCode($user))
        ->call('authenticate')
        ->assertHasNoErrors();
    $this->assertAuthenticatedAs($user, 'web');
});

it('pauses an unknown email the same way, so the pause reveals nothing', function () {
    foreach (range(1, 10) as $try) {
        attemptLogin('nobody@example.test', "wrong {$try}");

        if ($try === 5) {
            $this->travel(61)->seconds();
        }
    }

    $this->travel(61)->seconds();
    attemptLogin('nobody@example.test')->assertNotified('Too many login attempts');
});

it('forgets earlier failures after a successful sign-in', function () {
    $user = staffWithPassword();

    foreach (range(1, 5) as $try) {
        attemptLogin($user->email, "wrong {$try}");
    }

    $this->travel(61)->seconds();
    attemptLogin($user->email)->set('data.multiFactor.app.code', currentCode($user))->call('authenticate');
    $this->assertAuthenticatedAs($user, 'web');
    auth('web')->logout();
    $this->travel(61)->seconds();

    foreach (range(1, 5) as $try) {
        attemptLogin($user->email, "again {$try}");
    }

    // Without the reset this would be the 10th failure's pause; instead the
    // password is accepted and the code is asked for.
    $this->travel(61)->seconds();
    $login = attemptLogin($user->email)->assertHasNoErrors();
    expect($login->get('userUndertakingMultiFactorAuthentication'))->not->toBeNull();
});

it('records sign-ins, failures and pauses in the audit log, with the address and browser', function () {
    $user = staffWithPassword();

    attemptLogin($user->email, 'wrong');
    attemptLogin('nobody@example.test', 'wrong');
    attemptLogin($user->email)->set('data.multiFactor.app.code', currentCode($user))->call('authenticate');

    $entries = Activity::query()->where('log_name', 'access')->orderBy('id')->get();

    expect($entries->pluck('event')->all())->toBe(['sign_in_failed', 'sign_in_failed', 'signed_in'])
        ->and($entries[0]->subject_id)->toBe($user->id)
        ->and($entries[0]->getProperty('known_account'))->toBeTrue()
        ->and($entries[1]->subject_id)->toBeNull()
        ->and($entries[1]->getProperty('known_account'))->toBeFalse()
        ->and($entries[2]->causer_id)->toBe($user->id)
        ->and($entries[2]->getProperty('ip'))->toBe('127.0.0.1')
        ->and($entries[2]->getProperty('user_agent'))->toBeString();

    // An unknown email is not kept: it may be a password typed in the wrong box.
    expect(Activity::query()->where('properties', 'like', '%nobody@example.test%')->exists())->toBeFalse();
});

it('tells someone on the login page why they were signed out', function () {
    session()->flash(StaffSessions::SIGNED_OUT_REASON, 'You were signed out after 30 minutes without activity.');

    Livewire::test(StaffLogin::class)->assertNotified('You were signed out after 30 minutes without activity.');
});
