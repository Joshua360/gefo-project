<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\IdentityAdministration\Filament\Pages\Auth\EditStaffProfile;
use App\Modules\IdentityAdministration\Filament\Pages\Auth\RequestStaffPasswordReset;
use App\Modules\IdentityAdministration\Notifications\PasswordWasChanged;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\Mailer\Exception\TransportException;

/*
| Passwords (ST1, ST2): at least 12 characters, at most 72 bytes, not breached;
| "Forgot password" that reveals nothing; a reset that still needs two-factor.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel('admin');
    Notification::fake();
    // No test reaches the real Have I Been Pwned service.
    FakePwnedPasswords::$answer = '';
    Http::preventStrayRequests();
    Http::fake(['api.pwnedpasswords.com/*' => static function () {
        $answer = FakePwnedPasswords::$answer;

        return $answer instanceof Closure ? $answer() : (is_int($answer) ? Http::response('', $answer) : Http::response($answer));
    }]);
    // A mailer that delivers; the tests' own array mailer only keeps messages.
    config(['mail.default' => 'smtp']);
});

/** What the fake Have I Been Pwned answers: a body, an HTTP status, or a closure that throws. */
final class FakePwnedPasswords
{
    public static string|int|Closure $answer = '';
}

function passwordHolder(array $attributes = []): User
{
    $user = User::factory()->withTwoFactor()->create(['password' => Hash::make('the old password here'), ...$attributes]);
    $user->assignRole(Role::DataClerk->value);

    return $user;
}

function passwordPasses(string $password): bool
{
    return Validator::make(['password' => $password], ['password' => PasswordRule::default()])->passes();
}

/** Makes Have I Been Pwned report $password as breached. */
function pwned(string $password): void
{
    $suffix = substr(strtoupper(sha1($password)), 5);
    FakePwnedPasswords::$answer = "{$suffix}:120\r\nABCDEF0123456789ABCDEF0123456789ABC:3";
}

it('asks for at least 12 characters and at most 72 bytes, with no other rules', function (string $password, bool $passes) {
    expect(passwordPasses($password))->toBe($passes);
})->with([
    '11 characters' => ['abcdefghijk', false],
    '12 lower-case letters' => ['abcdefghijkl', true],
    '72 characters' => [str_repeat('a', 72), true],
    '73 characters' => [str_repeat('a', 73), false],
    '37 accented letters, 74 bytes' => [str_repeat('é', 37), false],
    'a phrase with spaces' => ['four words make a phrase', true],
]);

it('refuses a password on the breached list, sending only 5 characters of its hash', function () {
    pwned('Password12345');

    expect(passwordPasses('Password12345'))->toBeFalse();

    Http::assertSent(fn ($request) => $request->url() === 'https://api.pwnedpasswords.com/range/'.substr(strtoupper(sha1('Password12345')), 0, 5)
        && ! str_contains($request->url().$request->body(), 'Password12345'));
});

it('accepts the password when the breached-password service is down', function () {
    FakePwnedPasswords::$answer = 503;
    expect(passwordPasses('a perfectly fine phrase'))->toBeTrue();

    FakePwnedPasswords::$answer = fn () => throw new ConnectionException('unreachable');
    expect(passwordPasses('a perfectly fine phrase'))->toBeTrue();
});

it('emails a reset link to staff who may use the panel', function () {
    $user = passwordHolder();

    Livewire::test(RequestStaffPasswordReset::class)
        ->fillForm(['email' => strtoupper($user->email)])
        ->call('request')
        ->assertNotified('Check your email')
        ->assertFormSet(['email' => null]);

    Notification::assertSentTo($user, ResetPasswordNotification::class);
    expect(Activity::query()->where('event', 'password_reset_requested')->where('subject_id', $user->id)->exists())->toBeTrue();
});

it('makes no reset link where this server cannot send email, and answers the same', function () {
    config(['mail.default' => 'log']);
    Log::spy();
    $user = passwordHolder();

    Livewire::test(RequestStaffPasswordReset::class)
        ->fillForm(['email' => $user->email])
        ->call('request')
        ->assertNotified('Check your email')
        ->assertFormSet(['email' => null]);

    expect(DB::table('password_reset_tokens')->count())->toBe(0)
        ->and(Activity::query()->where('event', 'password_reset_requested')->exists())->toBeFalse();
    Notification::assertNothingSent();
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => str_contains($message, 'no reset link was made') && $context === ['user_id' => $user->id]);
});

it('answers the same, and leaves no link, when the mail server refuses the reset email', function () {
    Exceptions::fake();
    mailServerRefuses();
    $user = passwordHolder();

    Livewire::test(RequestStaffPasswordReset::class)
        ->fillForm(['email' => $user->email])
        ->call('request')
        ->assertNotified('Check your email')
        ->assertFormSet(['email' => null]);

    expect(DB::table('password_reset_tokens')->count())->toBe(0)
        ->and(Activity::query()->where('event', 'password_reset_requested')->exists())->toBeFalse();
    Exceptions::assertReported(TransportException::class);
});

it('answers the same, and sends nothing, for anyone else', function (Closure $email) {
    $address = $email();

    Livewire::test(RequestStaffPasswordReset::class)
        ->fillForm(['email' => $address])
        ->call('request')
        ->assertNotified('Check your email')
        ->assertFormSet(['email' => null])
        ->assertHasNoFormErrors();

    Notification::assertNothingSent();
})->with([
    'an unknown email' => [fn () => 'nobody@example.test'],
    'a deactivated account' => [fn () => passwordHolder(['deactivated_at' => now()])->email],
    'someone who has not accepted their invitation' => [fn () => tap(User::factory()->invited()->create(), fn ($u) => $u->assignRole(Role::DataClerk->value))->email],
    'an account without a role' => [fn () => User::factory()->create()->email],
]);

it('resets the password, emails a notice, and still asks for two-factor afterwards', function () {
    $user = passwordHolder();
    $token = Password::broker('users')->createToken($user);

    Livewire::test(ResetPassword::class, ['email' => $user->email, 'token' => $token])
        ->fillForm(['password' => 'a brand new pass phrase', 'passwordConfirmation' => 'a brand new pass phrase'])
        ->call('resetPassword')
        ->assertHasNoFormErrors()
        ->assertRedirect(Filament::getLoginUrl());

    expect(Hash::check('a brand new pass phrase', (string) $user->fresh()->password))->toBeTrue()
        ->and(Activity::query()->where('event', 'password_reset')->where('subject_id', $user->id)->exists())->toBeTrue();
    Notification::assertSentTo($user, PasswordWasChanged::class);
    // The reset signs nobody in: the next login asks for the code as usual.
    $this->assertGuest('web');
});

it('refuses a breached password on the reset page', function () {
    $user = passwordHolder();
    $token = Password::broker('users')->createToken($user);
    pwned('Password12345!');

    Livewire::test(ResetPassword::class, ['email' => $user->email, 'token' => $token])
        ->fillForm(['password' => 'Password12345!', 'passwordConfirmation' => 'Password12345!'])
        ->call('resetPassword')
        ->assertHasFormErrors(['password']);
});

it('changes the password on the profile only with the current one, and records it', function () {
    $user = passwordHolder();
    $this->actingAs($user, 'web');

    Livewire::test(EditStaffProfile::class)
        ->fillForm(['password' => 'a changed pass phrase', 'passwordConfirmation' => 'a changed pass phrase', 'currentPassword' => 'not it'])
        ->call('save')
        ->assertHasFormErrors(['currentPassword']);

    Livewire::test(EditStaffProfile::class)
        ->fillForm(['password' => 'a changed pass phrase', 'passwordConfirmation' => 'a changed pass phrase', 'currentPassword' => 'the old password here'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Hash::check('a changed pass phrase', (string) $user->fresh()->password))->toBeTrue()
        ->and(Activity::query()->where('event', 'password_changed')->where('subject_id', $user->id)->count())->toBe(1);
    Notification::assertSentTo($user, PasswordWasChanged::class);
});

it('does not let staff change their own email address', function () {
    $user = passwordHolder(['email' => 'clerk@example.test']);
    $this->actingAs($user, 'web');

    // The field is read-only; even a request that sets it, with the right
    // current password, saves the name and leaves the email alone.
    Livewire::test(EditStaffProfile::class)
        ->fillForm(['name' => 'Renamed Clerk', 'email' => 'someone-else@example.test', 'currentPassword' => 'the old password here'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($user->fresh())->name->toBe('Renamed Clerk')->email->toBe('clerk@example.test');
});
