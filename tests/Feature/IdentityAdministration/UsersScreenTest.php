<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Access\StaffSessions;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\IdentityAdministration\Filament\Resources\Users\Pages\ListUsers;
use App\Modules\IdentityAdministration\Notifications\StaffInvitation;
use App\Modules\IdentityAdministration\Notifications\TwoFactorWasReset;
use App\Modules\IdentityAdministration\Users\ChangeStaffAccess;
use App\Modules\IdentityAdministration\Users\DeactivateStaffMember;
use App\Modules\IdentityAdministration\Users\ResetTwoFactor;
use App\Modules\IdentityAdministration\Users\StaffAccessGrant;
use App\Modules\IdentityAdministration\Users\StaffManagementRefused;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| The Users screen (step 5b, UJ9): only the super admin manages accounts, nobody
| manages their own, the last active super admin stays, and every change is in
| the audit log.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel('admin');
    Notification::fake();
    Http::preventStrayRequests();
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
    config(['mail.default' => 'smtp']);

    $this->admin = staffAccount(Role::SuperAdmin, ['name' => 'Ada Admin', 'email' => 'ada@example.test']);
    $this->actingAs($this->admin);
});

/** @param  array<string, mixed>  $attributes */
function staffAccount(?Role $role, array $attributes = []): User
{
    $user = User::factory()->withTwoFactor()->create($attributes);

    if ($role !== null) {
        $user->assignRole($role->value);
    }

    return $user;
}

function usersScreen(): Testable
{
    return Livewire::test(ListUsers::class);
}

function lastAccessEntry(string $event): Activity
{
    return Activity::query()->where('event', $event)->latest('id')->firstOrFail();
}

/** The link shown in place of an email, read from the open "Pass this link on" window. */
function shownInvitationLink(Testable $screen): string
{
    $mounted = $screen->instance()->mountedActions;

    expect($mounted)->toHaveCount(1)
        ->and($mounted[0]['name'])->toBe('invitationLink');

    return (string) $mounted[0]['data']['link'];
}

it('opens only for the super admin', function (Role $role) {
    $this->actingAs(staffAccount($role))->get('/admin/users')->assertForbidden();
})->with([Role::DataClerk, Role::AgencyStaff, Role::OfpApprover, Role::ContentEditor]);

it('lists each person with their role, projects, status, two-factor and last sign-in', function () {
    $undp = Agency::factory()->create(['code' => 'UNDP']);
    $agencyStaff = staffAccount(Role::AgencyStaff, ['name' => 'Wanjiru Agency']);
    $agencyStaff->agencies()->attach($undp);
    $agencyStaff->assignedProjects()->attach(Project::factory()->count(2)->create());

    $invited = User::factory()->invited()->create(['name' => 'Otieno Invited']);
    $invited->assignRole(Role::DataClerk->value);
    $asking = User::factory()->invited()->create(['name' => 'Akinyi Asking', 'invitation_requested_at' => now()]);
    $asking->assignRole(Role::DataClerk->value);
    $gone = staffAccount(Role::ContentEditor, ['name' => 'Kamau Gone', 'deactivated_at' => now()]);

    usersScreen()
        ->assertCanSeeTableRecords([$this->admin, $agencyStaff, $invited, $asking, $gone])
        ->assertSee(['All of UNDP + 2 projects', 'All projects', 'Agency staff', 'Super admin'])
        ->assertSee(['Invited', 'Asks for a new invitation', 'Deactivated', 'Active', 'Never']);
});

it('invites someone by email, with their role and agencies, and logs it', function () {
    $undp = Agency::factory()->create(['code' => 'UNDP']);
    $project = Project::factory()->create(['gef_project_id' => '9071']);

    usersScreen()
        ->callAction('invite', [
            'name' => 'Wanjiru Agency',
            'email' => 'Wanjiru@Example.test',
            'role' => Role::AgencyStaff->value,
            'agencies' => [$undp->id],
            'projects' => [$project->id],
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('Invitation sent to Wanjiru@Example.test.');

    $invitee = User::query()->where('email', 'wanjiru@example.test')->sole();

    expect($invitee->hasJoined())->toBeFalse()
        ->and($invitee->staffRole())->toBe(Role::AgencyStaff)
        ->and($invitee->agencies->pluck('code')->all())->toBe(['UNDP'])
        ->and($invitee->assignedProjects->pluck('gef_project_id')->all())->toBe(['9071']);
    Notification::assertSentTo($invitee, StaffInvitation::class);

    $entry = lastAccessEntry('invitation_sent');
    expect($entry->causer?->is($this->admin))->toBeTrue()
        ->and($entry->subject?->is($invitee))->toBeTrue()
        ->and($entry->getProperty('role'))->toBe('agency_staff')
        ->and($entry->getProperty('agencies'))->toBe(['UNDP'])
        ->and($entry->getProperty('projects'))->toBe(['9071'])
        ->and($entry->getProperty('delivered_by'))->toBe('email');
});

it('shows the link once instead, where this server cannot send email', function () {
    config(['mail.default' => 'log']);

    $screen = usersScreen()->callAction('invite', [
        'name' => 'Otieno Clerk',
        'email' => 'otieno@example.test',
        'role' => Role::DataClerk->value,
    ]);

    $link = shownInvitationLink($screen);

    expect($link)->toContain('/admin/invitation/accept?')
        ->and(lastAccessEntry('invitation_sent')->getProperty('delivered_by'))->toBe('shown_to_operator');
    Notification::assertNothingSent();

    $this->post('/logout');
    $this->get($link)->assertOk()->assertSee('Set my password');
});

it('needs agencies or projects for agency staff, and gives other roles neither', function () {
    usersScreen()
        ->callAction('invite', ['name' => 'No Access', 'email' => 'none@example.test', 'role' => Role::AgencyStaff->value])
        ->assertHasActionErrors(['agencies', 'projects']);

    expect(User::query()->where('email', 'none@example.test')->exists())->toBeFalse();

    $agency = Agency::factory()->create();
    usersScreen()->callAction('invite', [
        'name' => 'Clerk',
        'email' => 'clerk@example.test',
        'role' => Role::DataClerk->value,
        'agencies' => [$agency->id],
    ])->assertHasNoActionErrors();

    expect(User::query()->where('email', 'clerk@example.test')->sole()->agencies()->exists())->toBeFalse();
});

it('refuses an email that already has an account or an invitation', function () {
    staffAccount(Role::DataClerk, ['email' => 'joined@example.test']);
    User::factory()->invited()->create(['email' => 'waiting@example.test']);

    usersScreen()
        ->callAction('invite', ['name' => 'Again', 'email' => 'Joined@example.test', 'role' => Role::DataClerk->value])
        ->assertNotified('joined@example.test already has an account.');

    usersScreen()
        ->callAction('invite', ['name' => 'Again', 'email' => 'waiting@example.test', 'role' => Role::DataClerk->value])
        ->assertNotified('waiting@example.test has been invited already. Use “Send a new invitation” on their row.');

    expect(User::query()->count())->toBe(3);
});

it('sends a new invitation that replaces the earlier link, and answers a request for one', function () {
    config(['mail.default' => 'log']);
    $first = shownInvitationLink(usersScreen()->callAction('invite', [
        'name' => 'Otieno Clerk', 'email' => 'otieno@example.test', 'role' => Role::DataClerk->value,
    ]));
    $invitee = User::query()->where('email', 'otieno@example.test')->sole();
    $invitee->forceFill(['invitation_requested_at' => now()])->save();

    $second = shownInvitationLink(usersScreen()->callAction(TestAction::make('resendInvitation')->table($invitee)));

    expect($second)->not->toBe($first)
        ->and($invitee->fresh()->invitation_requested_at)->toBeNull()
        ->and(lastAccessEntry('invitation_resent')->subject?->is($invitee))->toBeTrue();

    $this->post('/logout');
    $this->get($first)->assertOk()->assertSee('This invitation link no longer works');
    $this->get($second)->assertOk()->assertSee('Set my password');
});

it('changes role and access from the next click, logging before and after', function () {
    $undp = Agency::factory()->create(['code' => 'UNDP']);
    $fao = Agency::factory()->create(['code' => 'FAO']);
    $undpProject = Project::factory()->implementedBy($undp)->create();
    $faoProject = Project::factory()->implementedBy($fao)->create(['gef_project_id' => '5501']);
    $person = staffAccount(Role::AgencyStaff, ['name' => 'Wanjiru Agency']);
    $person->agencies()->attach($undp);

    usersScreen()
        ->callAction(TestAction::make('changeAccess')->table($person), [
            'role' => Role::AgencyStaff->value,
            'agencies' => [$fao->id],
            'projects' => [],
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('Saved. It applies from their next click.');

    expect(Project::query()->visibleTo($person->fresh())->pluck('id')->all())->toBe([$faoProject->id]);

    $entry = lastAccessEntry('access_changed');
    expect($entry->getProperty('before'))->toBe(['role' => 'agency_staff', 'agencies' => ['UNDP'], 'projects' => []])
        ->and($entry->getProperty('after'))->toBe(['role' => 'agency_staff', 'agencies' => ['FAO'], 'projects' => []])
        ->and($undpProject->isVisibleTo($person->fresh()))->toBeFalse();

    usersScreen()->callAction(TestAction::make('changeAccess')->table($person), ['role' => Role::DataClerk->value]);

    expect($person->fresh()->staffRole())->toBe(Role::DataClerk)
        ->and($person->agencies()->exists())->toBeFalse();
});

it('resets two-factor: clears it, ends every session, and emails the person', function () {
    $person = staffAccount(Role::DataClerk);

    usersScreen()
        ->callAction(TestAction::make('resetTwoFactor')->table($person))
        ->assertNotified("Two-factor reset for {$person->name}.");

    $person->refresh();
    expect($person->hasTwoFactor())->toBeFalse()
        ->and($person->app_authentication_recovery_codes)->toBeNull()
        ->and($person->sessions_revoked_at)->not->toBeNull()
        ->and(lastAccessEntry('two_factor_reset')->causer?->is($this->admin))->toBeTrue()
        ->and(Activity::query()->where('event', 'two_factor_removed')->exists())->toBeFalse();
    Notification::assertSentTo($person, TwoFactorWasReset::class);

    // A session that began before the reset ends at its next request...
    $before = (int) now()->subMinute()->format('Uu');
    $this->actingAs($person)->withSession([StaffSessions::SIGNED_IN_AT => $before])
        ->get('/admin')
        ->assertRedirect(Filament::getLoginUrl())
        ->assertSessionHas(StaffSessions::SIGNED_OUT_REASON);
    $this->assertGuest('web');
    expect(lastAccessEntry('signed_out_revoked')->subject?->is($person))->toBeTrue();

    // ...and one begun after it goes on to set up two-factor again.
    $this->travel(2)->seconds();
    $this->actingAs($person)->withSession([StaffSessions::SIGNED_IN_AT => (int) now()->format('Uu')])
        ->get('/admin')
        ->assertRedirect(Filament::getPanel('admin')->getSetUpRequiredMultiFactorAuthenticationUrl());
});

it('ends sessions on /platform too, and a session with no recorded start counts as ended', function () {
    $person = staffAccount(Role::DataClerk);
    app(ResetTwoFactor::class)($this->admin, $person);

    $this->actingAs($person->fresh())->get('/platform')->assertRedirect(Filament::getLoginUrl());
    $this->assertGuest('web');
});

it('deactivates and reactivates, withdrawing an unused invitation', function () {
    config(['mail.default' => 'log']);
    $link = shownInvitationLink(usersScreen()->callAction('invite', [
        'name' => 'Otieno Clerk', 'email' => 'otieno@example.test', 'role' => Role::DataClerk->value,
    ]));
    $invitee = User::query()->where('email', 'otieno@example.test')->sole();

    usersScreen()->callAction(TestAction::make('deactivate')->table($invitee))->assertNotified('Otieno Clerk is deactivated.');

    expect($invitee->fresh()->isDeactivated())->toBeTrue()
        ->and(lastAccessEntry('deactivated')->causer?->is($this->admin))->toBeTrue();

    usersScreen()
        ->callAction(TestAction::make('reactivate')->table($invitee))
        ->assertNotified('Otieno Clerk is active again.');

    expect($invitee->fresh()->isDeactivated())->toBeFalse()
        ->and(lastAccessEntry('reactivated')->subject?->is($invitee))->toBeTrue();

    $this->post('/logout');
    $this->get($link)->assertOk()->assertSee('This invitation link no longer works');
});

it('lets nobody manage their own account, and deletes no account', function () {
    $other = staffAccount(Role::DataClerk);
    // A second super admin, so the last-super-admin rule doesn't answer first.
    staffAccount(Role::SuperAdmin);

    usersScreen()
        ->assertActionHidden(TestAction::make('changeAccess')->table($this->admin))
        ->assertActionHidden(TestAction::make('resetTwoFactor')->table($this->admin))
        ->assertActionHidden(TestAction::make('deactivate')->table($this->admin))
        ->assertActionVisible(TestAction::make('deactivate')->table($other));

    expect($this->admin->can('delete', $other))->toBeFalse()
        ->and($this->admin->can('update', $other))->toBeFalse()
        ->and(fn () => app(DeactivateStaffMember::class)($this->admin, $this->admin))
        ->toThrow(StaffManagementRefused::class, 'You can’t deactivate your own account.')
        ->and(fn () => app(ChangeStaffAccess::class)($this->admin, $this->admin, StaffAccessGrant::from(Role::DataClerk)))
        ->toThrow(StaffManagementRefused::class, 'You can’t change your own role or access.')
        ->and(fn () => app(ResetTwoFactor::class)($this->admin, $this->admin))
        ->toThrow(StaffManagementRefused::class, 'To change your own two-factor, use your profile.')
        ->and($this->admin->fresh()->hasRole(Role::SuperAdmin->value))->toBeTrue()
        ->and($this->admin->fresh()->isDeactivated())->toBeFalse();
});

it('always keeps an active super admin', function () {
    $second = staffAccount(Role::SuperAdmin, ['name' => 'Second Admin']);

    // With two, either may go.
    usersScreen()->callAction(TestAction::make('deactivate')->table($second))->assertNotified('Second Admin is deactivated.');

    // Now Ada is the last: nobody can deactivate her or take her role, even
    // from outside the screen.
    expect(fn () => app(DeactivateStaffMember::class)($second, $this->admin))
        ->toThrow(StaffManagementRefused::class, 'Ada Admin is the only active super admin.')
        ->and(fn () => app(ChangeStaffAccess::class)($second, $this->admin, StaffAccessGrant::from(Role::OfpApprover)))
        ->toThrow(StaffManagementRefused::class, 'Ada Admin is the only active super admin.')
        ->and($this->admin->fresh()->hasRole(Role::SuperAdmin->value))->toBeTrue()
        ->and($this->admin->fresh()->isDeactivated())->toBeFalse();

    // An invited super admin who hasn't joined doesn't count.
    $invited = User::factory()->invited()->create();
    $invited->assignRole(Role::SuperAdmin->value);
    expect(fn () => app(DeactivateStaffMember::class)($second, $this->admin))->toThrow(StaffManagementRefused::class);
});

it('gives agencies and projects only to agency staff, whatever the form sends', function () {
    $agency = Agency::factory()->create();
    $project = Project::factory()->create();

    $grant = StaffAccessGrant::from(Role::DataClerk, [$agency->id], [$project->id]);

    expect($grant->agencyIds)->toBe([])
        ->and($grant->projectIds)->toBe([])
        ->and(StaffAccessGrant::from(Role::AgencyStaff, [(string) $agency->id, $agency->id])->agencyIds)->toBe([$agency->id]);
});

it('refuses agencies or projects that do not exist', function () {
    expect(fn () => StaffAccessGrant::from(Role::AgencyStaff, [999999]))
        ->toThrow(StaffManagementRefused::class, 'no longer exists')
        ->and(fn () => StaffAccessGrant::from('not_a_role'))
        ->toThrow(StaffManagementRefused::class, 'Choose a role.');
});
