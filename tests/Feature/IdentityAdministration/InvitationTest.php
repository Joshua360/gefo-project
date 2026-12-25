<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\IdentityAdministration\Filament\Pages\Auth\AcceptInvitation;
use App\Modules\IdentityAdministration\Notifications\InvitationWasRequested;
use App\Modules\IdentityAdministration\Notifications\StaffInvitation;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Mailer\Exception\TransportException;

/*
| Invitations are the only way in (ST1, UJ9). The first super admin comes from
| `gef:create-super-admin`; the link sets a password once, within 72 hours.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel('admin');
    Notification::fake();
    Http::preventStrayRequests();
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
    // A mailer that delivers; the tests' own array mailer only keeps messages.
    config(['mail.default' => 'smtp']);
});

/** Runs the command with --show-link and returns the link it printed. */
function inviteSuperAdminWithLink(string $email = 'ict.officer@example.test'): string
{
    expect(Artisan::call('gef:create-super-admin', ['email' => $email, '--name' => 'ICT Officer', '--show-link' => true]))->toBe(0);
    preg_match('~https?://\S+~', Artisan::output(), $match);

    return $match[0];
}

/** @return array{email: string, token: string} */
function invitationParts(string $link): array
{
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

    return ['email' => (string) $query['email'], 'token' => (string) $query['token']];
}

function acceptInvitation(string $link, string $password = 'my first pass phrase'): Testable
{
    return Livewire::test(AcceptInvitation::class, invitationParts($link))
        ->fillForm(['password' => $password, 'passwordConfirmation' => $password])
        ->call('resetPassword');
}

it('creates the first super admin and emails them an invitation', function () {
    $this->artisan('gef:create-super-admin', ['email' => 'ICT.Officer@example.test', '--name' => 'ICT Officer'])
        ->expectsOutputToContain('Invited ict.officer@example.test as super admin')
        ->assertSuccessful();

    $user = User::query()->where('email', 'ict.officer@example.test')->sole();

    expect($user->hasRole(Role::SuperAdmin->value))->toBeTrue()
        ->and($user->hasJoined())->toBeFalse()
        ->and($user->name)->toBe('ICT Officer');
    Notification::assertSentTo($user, StaffInvitation::class);
    expect(Activity::query()->where('event', 'invitation_sent')->where('subject_id', $user->id)->sole()->getProperty('role'))
        ->toBe('super_admin');
});

it('prints the link instead of emailing it when asked, for when email is not working', function () {
    config(['mail.default' => 'log']);

    $link = inviteSuperAdminWithLink();

    expect($link)->toContain('/admin/invitation/accept?')
        ->and(Activity::query()->where('event', 'invitation_sent')->sole()->getProperty('delivered_by'))->toBe('shown_to_operator');
    Notification::assertNothingSent();
    $this->get($link)->assertOk()->assertSee('Accept your invitation');
});

it('creates nobody without email, unless asked to print the link', function () {
    config(['mail.default' => 'log']);

    $this->artisan('gef:create-super-admin', ['email' => 'ict.officer@example.test', '--name' => 'ICT Officer'])
        ->expectsOutputToContain('This server can’t send email yet')
        ->expectsOutputToContain('--show-link')
        ->assertFailed();

    expect(User::query()->count())->toBe(0)
        ->and(DB::table('staff_invitation_tokens')->count())->toBe(0)
        ->and(Activity::query()->where('event', 'invitation_sent')->exists())->toBeFalse();
    Notification::assertNothingSent();
});

it('changes nothing when the mail server refuses the invitation', function () {
    $waiting = User::factory()->invited()->create(['email' => 'ict.officer@example.test', 'name' => 'Old Name']);
    Exceptions::fake();
    mailServerRefuses();

    $this->artisan('gef:create-super-admin', ['email' => 'ict.officer@example.test', '--name' => 'ICT Officer'])
        ->expectsOutputToContain('The mail server didn’t take the invitation email')
        ->assertFailed();

    expect($waiting->fresh()->name)->toBe('Old Name')
        ->and($waiting->fresh()->hasRole(Role::SuperAdmin->value))->toBeFalse()
        ->and(DB::table('staff_invitation_tokens')->count())->toBe(0)
        ->and(Activity::query()->where('event', 'invitation_sent')->exists())->toBeFalse();
    Exceptions::assertReported(TransportException::class);
});

it('sets the password once, confirms the email, and sends the person to sign in', function () {
    $link = inviteSuperAdminWithLink();

    acceptInvitation($link)->assertHasNoFormErrors()->assertRedirect(Filament::getLoginUrl());

    $user = User::query()->where('email', 'ict.officer@example.test')->sole();
    expect(Hash::check('my first pass phrase', (string) $user->password))->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Activity::query()->where('event', 'invitation_accepted')->where('subject_id', $user->id)->exists())->toBeTrue();
    $this->assertGuest('web');

    // The link works once.
    Livewire::test(AcceptInvitation::class, invitationParts($link))->assertSee('This invitation link no longer works');
    acceptInvitation($link, 'someone else tries')->assertNoRedirect();
    expect(Hash::check('my first pass phrase', (string) $user->fresh()->password))->toBeTrue();
});

it('stops working after 72 hours', function () {
    $link = inviteSuperAdminWithLink();

    $this->travel(73)->hours();

    $this->get($link)->assertOk()->assertSee('This invitation link no longer works');
    acceptInvitation($link)->assertNoRedirect();
    expect(User::query()->where('email', 'ict.officer@example.test')->sole()->hasJoined())->toBeFalse();
});

it('refuses a link whose email or token was changed', function () {
    $link = inviteSuperAdminWithLink();
    User::factory()->invited()->create(['email' => 'other@example.test']);

    $this->get(str_replace('ict.officer%40example.test', 'other%40example.test', $link))->assertForbidden();

    $parts = invitationParts($link);
    Livewire::test(AcceptInvitation::class, [...$parts, 'token' => str_repeat('a', 64)])
        ->assertSee('This invitation link no longer works');
});

it('applies the password rules', function () {
    acceptInvitation(inviteSuperAdminWithLink(), 'too short')->assertHasFormErrors(['password']);
});

it('replaces the earlier link when run again for someone who has not joined', function () {
    $first = inviteSuperAdminWithLink();
    $this->travel(2)->minutes();
    $second = inviteSuperAdminWithLink();

    acceptInvitation($first)->assertNoRedirect();
    acceptInvitation($second)->assertRedirect(Filament::getLoginUrl());
});

it('refuses someone who has already joined, and changes nothing', function () {
    $user = User::factory()->create(['email' => 'joined@example.test']);
    $user->assignRole(Role::DataClerk->value);

    $this->artisan('gef:create-super-admin', ['email' => 'joined@example.test', '--name' => 'Joined'])
        ->expectsOutputToContain('already has an account')
        ->assertFailed();

    expect($user->fresh()->hasRole(Role::SuperAdmin->value))->toBeFalse();
    Notification::assertNothingSent();
});

it('refuses a missing name, a bad email, or missing roles', function () {
    $this->artisan('gef:create-super-admin', ['email' => 'ict.officer@example.test'])->assertFailed();
    $this->artisan('gef:create-super-admin', ['email' => 'not-an-email', '--name' => 'X'])->assertFailed();

    Spatie\Permission\Models\Role::query()->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->artisan('gef:create-super-admin', ['email' => 'ict.officer@example.test', '--name' => 'X'])
        ->expectsOutputToContain('ReferenceDataSeeder')
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
});

it('changes nothing when the person joined after the page was opened', function () {
    $link = inviteSuperAdminWithLink();
    $page = Livewire::test(AcceptInvitation::class, invitationParts($link))
        ->fillForm(['password' => 'my first pass phrase', 'passwordConfirmation' => 'my first pass phrase']);

    // In between, the person joins another way (a second tab, say).
    $user = User::query()->where('email', 'ict.officer@example.test')->sole();
    $user->forceFill(['password' => Hash::make('the password they chose')])->save();

    $page->call('resetPassword')->assertNoRedirect()->assertSee('This invitation link no longer works');

    expect(Hash::check('the password they chose', (string) $user->fresh()->password))->toBeTrue()
        ->and(Activity::query()->where('event', 'invitation_accepted')->exists())->toBeFalse();
});

it('lets a deactivated invitee in by neither link nor password', function () {
    $link = inviteSuperAdminWithLink();
    User::query()->where('email', 'ict.officer@example.test')->update(['deactivated_at' => now()]);

    Livewire::test(AcceptInvitation::class, invitationParts($link))->assertSee('This invitation link no longer works');
});

function askForNewInvitation(string $link): Testable
{
    return Livewire::test(AcceptInvitation::class, invitationParts($link))
        ->callAction(TestAction::make('askForNewInvitation')->schemaComponent('invitationActions', 'content'));
}

it('lets someone whose link expired ask for a new one, which tells the active super admins', function () {
    $admin = User::factory()->withTwoFactor()->create();
    $admin->assignRole(Role::SuperAdmin->value);
    $gone = User::factory()->withTwoFactor()->create(['deactivated_at' => now()]);
    $gone->assignRole(Role::SuperAdmin->value);
    $link = inviteSuperAdminWithLink();
    $invitee = User::query()->where('email', 'ict.officer@example.test')->sole();
    $this->travel(73)->hours();

    askForNewInvitation($link)->assertSee('The super admin has been told');

    Notification::assertSentTo($admin, InvitationWasRequested::class);
    Notification::assertNotSentTo([$gone, $invitee], InvitationWasRequested::class);
    expect($invitee->fresh()->invitation_requested_at)->not->toBeNull()
        ->and(Activity::query()->where('event', 'invitation_requested')->sole()->subject?->is($invitee))->toBeTrue();
});

it('tells the super admins at most once an hour per person', function () {
    $admin = User::factory()->withTwoFactor()->create();
    $admin->assignRole(Role::SuperAdmin->value);
    $link = inviteSuperAdminWithLink();
    $this->travel(73)->hours();

    askForNewInvitation($link)->assertSee('The super admin has been told');
    askForNewInvitation($link)->assertSee('The super admin has been told');

    Notification::assertSentToTimes($admin, InvitationWasRequested::class, 1);
    expect(Activity::query()->where('event', 'invitation_requested')->count())->toBe(1);
});

it('offers no request for a link that was used, or to a deactivated invitee', function () {
    $used = inviteSuperAdminWithLink();
    acceptInvitation($used)->assertRedirect(Filament::getLoginUrl());

    Livewire::test(AcceptInvitation::class, invitationParts($used))
        ->assertSee('This invitation link no longer works')
        ->assertDontSee('Ask for a new invitation');

    $link = inviteSuperAdminWithLink('second@example.test');
    User::query()->where('email', 'second@example.test')->update(['deactivated_at' => now()]);

    Livewire::test(AcceptInvitation::class, invitationParts($link))->assertDontSee('Ask for a new invitation');
    expect(Activity::query()->where('event', 'invitation_requested')->exists())->toBeFalse();
});
