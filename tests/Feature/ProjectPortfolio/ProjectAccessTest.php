<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->assigned = Project::factory()->create();
    $this->other = Project::factory()->published()->create();
});

function staffMember(?Role $role, Project ...$assignedTo): User
{
    $user = User::factory()->withTwoFactor()->create();

    if ($role !== null) {
        $user->assignRole($role->value);
    }

    foreach ($assignedTo as $project) {
        $project->assignedUsers()->attach($user);
    }

    return $user;
}

/** @return list<int> */
function reachableProjectIds(User $user): array
{
    return Project::query()->visibleTo($user)->orderBy('id')->pluck('id')->all();
}

it('lets clerks, approvers and super admins reach every project', function (Role $role) {
    expect(reachableProjectIds(staffMember($role)))->toBe([$this->assigned->id, $this->other->id]);
})->with([Role::DataClerk, Role::OfpApprover, Role::SuperAdmin]);

it('limits agency staff to the projects they are assigned to', function () {
    $agencyStaff = staffMember(Role::AgencyStaff, $this->assigned);

    expect(reachableProjectIds($agencyStaff))->toBe([$this->assigned->id])
        ->and($agencyStaff->can('viewInternal', $this->assigned))->toBeTrue()
        ->and($agencyStaff->can('updateTracking', $this->assigned))->toBeTrue()
        ->and($agencyStaff->can('uploadDocuments', $this->assigned))->toBeTrue()
        ->and($agencyStaff->can('viewInternal', $this->other))->toBeFalse()
        ->and($agencyStaff->can('updateTracking', $this->other))->toBeFalse()
        ->and($agencyStaff->can('viewRestrictedDocuments', $this->other))->toBeFalse();
});

it('gives no project access to content editors or to users without a role, even when assigned', function (?Role $role) {
    $user = staffMember($role, $this->assigned);

    expect(reachableProjectIds($user))->toBe([])
        ->and($user->can('viewInternal', $this->assigned))->toBeFalse()
        ->and($user->can('updateTracking', $this->assigned))->toBeFalse()
        ->and($user->can('viewRestrictedDocuments', $this->assigned))->toBeFalse();
})->with(['content editor' => Role::ContentEditor, 'no role' => null]);

it('lets only approvers and super admins publish', function (Role $role, bool $canPublish) {
    $user = staffMember($role, $this->assigned);

    expect($user->can('publish', $this->assigned))->toBe($canPublish);
})->with([
    'data clerk' => [Role::DataClerk, false],
    'agency staff on their own project' => [Role::AgencyStaff, false],
    'OFP approver' => [Role::OfpApprover, true],
    'content editor' => [Role::ContentEditor, false],
    'super admin' => [Role::SuperAdmin, true],
]);

it('refuses an approver whose account is deactivated, or has no two-factor yet', function () {
    $deactivated = staffMember(Role::OfpApprover);
    $deactivated->forceFill(['deactivated_at' => now()])->save();
    $withoutTwoFactor = User::factory()->create();
    $withoutTwoFactor->assignRole(Role::OfpApprover->value);

    foreach ([$deactivated, $withoutTwoFactor] as $user) {
        expect($user->can('viewInternal', $this->assigned))->toBeFalse()
            ->and($user->can('publish', $this->assigned))->toBeFalse()
            ->and($user->can('unpublish', $this->other))->toBeFalse()
            ->and($user->can('viewAny', Project::class))->toBeFalse();
    }
});

it('lets nobody create, edit or delete a project here, not even the super admin', function (string $ability) {
    $superAdmin = staffMember(Role::SuperAdmin);

    expect($superAdmin->can($ability, in_array($ability, ['create', 'deleteAny', 'forceDeleteAny', 'restoreAny', 'reorder'], true) ? Project::class : $this->assigned))->toBeFalse();
})->with(['create', 'update', 'delete', 'deleteAny', 'forceDelete', 'forceDeleteAny', 'restore', 'restoreAny', 'replicate', 'reorder']);

it('refuses everything to guests', function () {
    expect(auth()->guest())->toBeTrue()
        ->and(Gate::allows('viewInternal', $this->other))->toBeFalse()
        ->and(Gate::allows('publish', $this->other))->toBeFalse();
});

it('does not let a form publish a project by mass assignment', function () {
    $project = Project::factory()->create();

    $project->fill(['visibility' => 'published', 'published_at' => now()])->save();

    expect($project->fresh()->visibility->value)->toBe('draft')
        ->and($project->fresh()->published_at)->toBeNull();
});

it('gives agency staff every project their agency implements, including later ones, but not ones it only executes', function () {
    $undp = Agency::factory()->create(['code' => 'UNDP']);
    $implemented = Project::factory()->implementedBy($undp)->create();
    $executedOnly = Project::factory()->executedBy($undp)->create();
    $agencyStaff = staffMember(Role::AgencyStaff);
    $agencyStaff->agencies()->attach($undp);

    expect(reachableProjectIds($agencyStaff))->toBe([$implemented->id])
        ->and($agencyStaff->can('updateTracking', $implemented))->toBeTrue()
        ->and($agencyStaff->can('viewInternal', $executedOnly))->toBeFalse();

    $later = Project::factory()->implementedBy($undp)->create();

    expect(reachableProjectIds($agencyStaff))->toBe([$implemented->id, $later->id]);
});

it('adds projects given one by one to those of the agency', function () {
    $undp = Agency::factory()->create();
    $implemented = Project::factory()->implementedBy($undp)->create();
    $agencyStaff = staffMember(Role::AgencyStaff, $this->assigned);
    $agencyStaff->agencies()->attach($undp);

    expect(reachableProjectIds($agencyStaff))->toBe([$this->assigned->id, $implemented->id]);
});

it('gives an agency to nobody without project permissions', function () {
    $undp = Agency::factory()->create();
    Project::factory()->implementedBy($undp)->create();
    $editor = staffMember(Role::ContentEditor);
    $editor->agencies()->attach($undp);

    expect(reachableProjectIds($editor))->toBe([]);
});
