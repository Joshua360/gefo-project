<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\IdentityAdministration\Filament\Pages\Auth\AcceptInvitation;
use App\Modules\IdentityAdministration\Filament\Pages\Auth\StaffLogin;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

/*
| The audit log (step 5): append-only in the database, and never holding a
| password, code, recovery code or token.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel('admin');
    Notification::fake();
    Http::preventStrayRequests();
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
});

/** Runs $change in a savepoint and returns the PostgreSQL error code it failed with. */
function auditChangeError(Closure $change): ?string
{
    try {
        DB::transaction($change);
    } catch (QueryException $exception) {
        return (string) $exception->getCode();
    }

    return null;
}

it('refuses to change, delete or empty the audit log, even for the app', function () {
    $user = User::factory()->create();
    app(AuditTrail::class)->record(AuditEvent::SignedIn, $user, causer: $user);
    $id = DB::table('activity_log')->value('id');

    expect(auditChangeError(fn () => DB::table('activity_log')->where('id', $id)->update(['description' => 'edited'])))->toBe('55000')
        ->and(auditChangeError(fn () => DB::table('activity_log')->where('id', $id)->delete()))->toBe('55000')
        ->and(auditChangeError(fn () => DB::statement('TRUNCATE activity_log')))->toBe('55000')
        ->and(DB::table('activity_log')->where('id', $id)->value('description'))->toBe('Signed in');
});

it('refuses to roll back the migrations while they would lose an audit entry or an invitee', function () {
    $auditLog = require database_path('migrations/2026_12_24_100200_create_activity_log_table.php');
    $staffColumns = require database_path('migrations/2026_12_24_100000_add_staff_security_columns_to_users_table.php');

    $user = User::factory()->create();
    app(AuditTrail::class)->record(AuditEvent::SignedIn, $user, causer: $user);
    User::factory()->invited()->create();

    expect(fn () => $auditLog->down())->toThrow(RuntimeException::class, 'The audit log holds entries')
        ->and(fn () => $staffColumns->down())->toThrow(RuntimeException::class, 'Invited users without a password yet: 1.')
        ->and(DB::table('activity_log')->count())->toBe(1)
        ->and(User::query()->whereNull('password')->count())->toBe(1);
});

it('refuses details that would hold a secret', function (array $details) {
    app(AuditTrail::class)->record(AuditEvent::PasswordChanged, details: $details);
})->with([
    'a password' => [['password' => 'x']],
    'a token, nested' => [['link' => ['token' => 'x']]],
    'a recovery code' => [['Recovery_Code' => 'x']],
])->throws(LogicException::class);

it('holds no password, code, recovery code or token after the sign-in flows', function () {
    // An invitation, accepted with a password.
    Artisan::call('gef:create-super-admin', ['email' => 'ict.officer@example.test', '--name' => 'ICT Officer', '--show-link' => true]);
    preg_match('~https?://\S+~', Artisan::output(), $match);
    parse_str((string) parse_url($match[0], PHP_URL_QUERY), $invitation);
    Livewire::test(AcceptInvitation::class, ['email' => $invitation['email'], 'token' => $invitation['token']])
        ->fillForm(['password' => 'first secret phrase', 'passwordConfirmation' => 'first secret phrase'])
        ->call('resetPassword');

    // Two-factor, a failed and a good sign-in, then a password reset.
    $user = User::query()->where('email', 'ict.officer@example.test')->sole();
    $user->saveAppAuthenticationSecret($secret = app(Google2FA::class)->generateSecretKey());
    $user->saveAppAuthenticationRecoveryCodes([bcrypt('a-recovery-code')]);
    $code = app(Google2FA::class)->getCurrentOtp($secret);

    Livewire::test(StaffLogin::class)->fillForm(['email' => $user->email, 'password' => 'wrong secret phrase'])->call('authenticate');
    Livewire::test(StaffLogin::class)->fillForm(['email' => $user->email, 'password' => 'first secret phrase'])->call('authenticate')
        ->set('data.multiFactor.app.code', $code)->call('authenticate');
    expect(auth('web')->id())->toBe($user->id);
    auth('web')->logout();

    $resetToken = Password::broker('users')->createToken($user->fresh());
    Livewire::test(ResetPassword::class, ['email' => $user->email, 'token' => $resetToken])
        ->fillForm(['password' => 'second secret phrase', 'passwordConfirmation' => 'second secret phrase'])
        ->call('resetPassword');

    $log = DB::table('activity_log')->get()->toJson();

    expect(DB::table('activity_log')->orderBy('id')->pluck('event')->all())->toBe([
        'invitation_sent', 'invitation_accepted', 'two_factor_set_up',
        'sign_in_failed', 'signed_in', 'signed_out', 'password_reset',
    ]);

    foreach (['first secret phrase', 'wrong secret phrase', 'second secret phrase', $secret, $code, 'a-recovery-code', $invitation['token'], $resetToken] as $secretValue) {
        expect($log)->not->toContain($secretValue);
    }
});
