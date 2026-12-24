<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Access\StaffSessions;
use App\Modules\IdentityAdministration\Enums\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

/*
| Staff sessions (ST2, SA1): signed out after 30 idle minutes, and at the next
| request once deactivated. The same rules cover the panel and Joshua's local
| /platform and /members previews.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function signedInClerk(): User
{
    $user = User::factory()->withTwoFactor()->create();
    $user->assignRole(Role::DataClerk->value);

    return $user;
}

it('signs staff out after 30 minutes without a request, and says why', function (string $page) {
    $user = signedInClerk();
    $this->actingAs($user, 'web')->get($page)->assertOk();

    $this->travel(29)->minutes();
    $this->get($page)->assertOk();

    $this->travel(30)->minutes();
    $this->get($page)->assertRedirect('/admin/login');

    $this->assertGuest('web');
    expect(session(StaffSessions::SIGNED_OUT_REASON))->toContain('30 minutes without activity')
        ->and(Activity::query()->where('event', 'signed_out_idle')->where('subject_id', $user->id)->exists())->toBeTrue();
})->with(['the admin panel' => '/admin', 'the /platform preview' => '/platform', 'the /members preview' => '/members']);

it('ends a deactivated account\'s session at its next request', function (string $page) {
    $user = signedInClerk();
    $this->actingAs($user, 'web')->get($page)->assertOk();

    $user->forceFill(['deactivated_at' => now()])->save();

    $this->get($page)->assertRedirect('/admin/login');
    $this->assertGuest('web');
    expect(session(StaffSessions::SIGNED_OUT_REASON))->toContain('deactivated')
        ->and(Activity::query()->where('event', 'signed_out_deactivated')->where('subject_id', $user->id)->exists())->toBeTrue();
})->with(['the admin panel' => '/admin', 'the /platform preview' => '/platform']);

it('sends staff without two-factor to set it up before any /platform page', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::DataClerk->value);

    $this->actingAs($user, 'web')->get('/platform')
        ->assertRedirect(route('filament.admin.auth.multi-factor-authentication.set-up-required'));
});

it('opens the queue dashboard to the super admin with two-factor, and to nobody else', function () {
    $admin = User::factory()->withTwoFactor()->create();
    $admin->assignRole(Role::SuperAdmin->value);
    $adminWithoutTwoFactor = User::factory()->create();
    $adminWithoutTwoFactor->assignRole(Role::SuperAdmin->value);
    $approver = User::factory()->withTwoFactor()->create();
    $approver->assignRole(Role::OfpApprover->value);

    $this->actingAs($admin, 'web')->get('/horizon')->assertOk();
    $this->actingAs($adminWithoutTwoFactor, 'web')->get('/horizon')->assertForbidden();
    $this->actingAs($approver, 'web')->get('/horizon')->assertForbidden();

    $admin->forceFill(['deactivated_at' => now()])->save();
    $this->actingAs($admin, 'web')->get('/horizon')->assertForbidden();
});

it('keeps the panel to active staff with a role', function () {
    $panel = Filament\Facades\Filament::getPanel('admin');
    $clerk = signedInClerk();
    $noRole = User::factory()->withTwoFactor()->create();
    $deactivated = signedInClerk();
    $deactivated->forceFill(['deactivated_at' => now()])->save();

    expect($clerk->canAccessPanel($panel))->toBeTrue()
        ->and($noRole->canAccessPanel($panel))->toBeFalse()
        ->and($deactivated->canAccessPanel($panel))->toBeFalse();

    $this->actingAs($noRole, 'web')->get('/admin')->assertForbidden();
});

it('lets demo administrators into the panel only on local machines', function () {
    config(['gef_demo_auth.cms_admin_emails' => ['demo-admin@example.test']]);
    $demo = User::factory()->withTwoFactor()->create(['email' => 'demo-admin@example.test']);
    $panel = Filament\Facades\Filament::getPanel('admin');

    expect($demo->canAccessPanel($panel))->toBeTrue();

    $previous = app()->environment();
    app()->instance('env', 'production');

    try {
        expect($demo->canAccessPanel($panel))->toBeFalse();
    } finally {
        app()->instance('env', $previous);
    }
});
