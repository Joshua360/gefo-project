<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

/*
| Joshua's CMS checks one gate, gef-demo-cms. It lets in the demo
| administrators listed by email and, since F07, every role that holds the
| cms.publish permission.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['gef_demo_auth.cms_admin_emails' => ['demo-admin@example.test']]);
});

function userWithRole(?Role $role): User
{
    $user = User::factory()->create();

    if ($role !== null) {
        $user->assignRole($role->value);
    }

    return $user;
}

it('opens the CMS to the roles that publish news and pages, and to no other', function (?Role $role, bool $allowed) {
    $user = userWithRole($role);

    expect(Gate::forUser($user)->allows('gef-demo-cms'))->toBe($allowed)
        ->and($user->canAccessPanel(Filament::getPanel('admin')))->toBe($allowed);
})->with([
    'content editor' => [Role::ContentEditor, true],
    'OFP approver' => [Role::OfpApprover, true],
    'super admin' => [Role::SuperAdmin, true],
    'data clerk' => [Role::DataClerk, false],
    'agency staff' => [Role::AgencyStaff, false],
    'no role' => [null, false],
]);

it('still opens the CMS to the demo administrators listed by email', function () {
    $admin = User::factory()->create(['email' => 'Demo-Admin@example.test']);

    expect(Gate::forUser($admin)->allows('gef-demo-cms'))->toBeTrue();
});

it('lets a content editor open a CMS screen that agency staff cannot', function () {
    $editor = userWithRole(Role::ContentEditor);
    $staff = userWithRole(Role::AgencyStaff);

    // The admin panel only runs locally for now; Joshua's CMS tests do the same.
    $previous = app()->environment();
    app()->instance('env', 'local');

    try {
        $this->actingAs($editor, 'web')->get('/admin/cms-activity')->assertOk();
        $this->actingAs($staff, 'web')->get('/admin/cms-activity')->assertForbidden();
    } finally {
        app()->instance('env', $previous);
    }
});
