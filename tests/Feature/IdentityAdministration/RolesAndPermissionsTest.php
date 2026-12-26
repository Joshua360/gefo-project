<?php

use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Policies\ProjectPolicy;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as RoleModel;

uses(RefreshDatabase::class);

/*
| The access table from the user journeys (build plan D11), written out by
| hand so a change to the Role enum that doesn't match it fails here.
*/
dataset('access table', [
    'data clerk' => ['data_clerk', [
        'projects.access_all', 'projects.view_internal', 'projects.edit_tracking', 'projects.propose_correction',
        'documents.view_restricted', 'documents.upload', 'sync.fetch', 'sync.resolve',
    ]],
    'agency staff' => ['agency_staff', [
        'projects.view_internal', 'projects.edit_tracking', 'projects.propose_correction',
        'documents.view_restricted', 'documents.upload', 'updates.answer',
    ]],
    'OFP approver' => ['ofp_approver', [
        'projects.access_all', 'projects.view_internal', 'projects.edit_tracking', 'projects.propose_correction',
        'projects.publish', 'documents.view_restricted', 'documents.upload', 'sync.fetch', 'sync.resolve',
        'sync.upload_file', 'cms.publish', 'audit.view', 'dashboard.view', 'updates.request', 'star.manage',
    ]],
    'content editor' => ['content_editor', ['cms.publish', 'community.moderate']],
    'super admin' => ['super_admin', [
        'projects.access_all', 'projects.view_internal', 'projects.edit_tracking', 'projects.propose_correction',
        'projects.publish', 'documents.view_restricted', 'documents.upload', 'sync.fetch', 'sync.resolve',
        'sync.upload_file', 'cms.publish', 'community.moderate', 'audit.view', 'dashboard.view', 'updates.request', 'updates.answer', 'star.manage', 'users.manage',
    ]],
]);

it('gives each role exactly the permissions in the access table', function (string $role, array $expected) {
    $this->seed(RolesAndPermissionsSeeder::class);

    $granted = RoleModel::findByName($role, 'web')->permissions->pluck('name')->sort()->values()->all();

    expect($granted)->toBe(collect($expected)->sort()->values()->all());
})->with('access table');

it('creates the five staff roles and nothing else', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(RoleModel::query()->pluck('name')->sort()->values()->all())
        ->toBe(['agency_staff', 'content_editor', 'data_clerk', 'ofp_approver', 'super_admin']);
});

it('can run again, and takes away a permission the table no longer gives', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    RoleModel::findByName(Role::ContentEditor->value, 'web')->givePermissionTo(Permission::UsersManage->value);

    $this->seed(RolesAndPermissionsSeeder::class);

    expect(RoleModel::findByName(Role::ContentEditor->value, 'web')->hasPermissionTo(Permission::UsersManage->value))->toBeFalse()
        ->and(RoleModel::query()->count())->toBe(5);
});

it('names no permission after a policy method, so no permission can skip a policy', function () {
    $policyMethods = get_class_methods(ProjectPolicy::class);

    foreach (Permission::cases() as $permission) {
        expect($permission->value)->toContain('.')
            ->and($policyMethods)->not->toContain($permission->value);
    }
});
