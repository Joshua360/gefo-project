<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

/*
| Joshua's CMS checks one gate, gef-demo-cms. Since step 5 it means an active
| staff member with two-factor set up who holds cms.publish. On local machines
| (and in these tests) the demo administrators listed by email count too.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['gef_demo_auth.cms_admin_emails' => ['demo-admin@example.test']]);
});

function cmsUser(?Role $role, bool $twoFactor = true): User
{
    $factory = User::factory();
    $user = ($twoFactor ? $factory->withTwoFactor() : $factory)->create();

    if ($role !== null) {
        $user->assignRole($role->value);
    }

    return $user;
}

it('opens the CMS to the roles that publish news and pages, and to no other', function (?Role $role, bool $allowed) {
    expect(Gate::forUser(cmsUser($role))->allows('gef-demo-cms'))->toBe($allowed);
})->with([
    'content editor' => [Role::ContentEditor, true],
    'OFP approver' => [Role::OfpApprover, true],
    'super admin' => [Role::SuperAdmin, true],
    'data clerk' => [Role::DataClerk, false],
    'agency staff' => [Role::AgencyStaff, false],
    'no role' => [null, false],
]);

it('keeps the CMS closed until two-factor is set up', function () {
    expect(Gate::forUser(cmsUser(Role::ContentEditor, twoFactor: false))->allows('gef-demo-cms'))->toBeFalse();
});

it('keeps the CMS closed to a deactivated content editor', function () {
    $editor = cmsUser(Role::ContentEditor);
    $editor->forceFill(['deactivated_at' => now()])->save();

    expect(Gate::forUser($editor)->allows('gef-demo-cms'))->toBeFalse();
});

it('still opens the CMS to the demo administrators listed by email, with two-factor', function () {
    $admin = User::factory()->withTwoFactor()->create(['email' => 'Demo-Admin@example.test']);
    $withoutTwoFactor = User::factory()->create(['email' => 'demo-admin@example.test.other']);
    config(['gef_demo_auth.cms_admin_emails' => ['demo-admin@example.test', 'demo-admin@example.test.other']]);

    expect(Gate::forUser($admin)->allows('gef-demo-cms'))->toBeTrue()
        ->and(Gate::forUser($withoutTwoFactor)->allows('gef-demo-cms'))->toBeFalse();
});

it('ignores the demo email list outside local machines', function () {
    $admin = User::factory()->withTwoFactor()->create(['email' => 'demo-admin@example.test']);
    $previous = app()->environment();
    app()->instance('env', 'production');

    try {
        expect(Gate::forUser($admin)->allows('gef-demo-cms'))->toBeFalse();
    } finally {
        app()->instance('env', $previous);
    }
});

it('lets a content editor open a CMS screen that agency staff cannot', function () {
    $this->actingAs(cmsUser(Role::ContentEditor), 'web')->get('/admin/cms-activity')->assertOk();
    $this->actingAs(cmsUser(Role::AgencyStaff), 'web')->get('/admin/cms-activity')->assertForbidden();
});
