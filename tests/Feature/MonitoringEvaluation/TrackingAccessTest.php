<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Enums\MilestoneStatus;
use App\Modules\MonitoringEvaluation\Enums\PerformanceRating;
use App\Modules\MonitoringEvaluation\Enums\RiskRating;
use App\Modules\MonitoringEvaluation\Models\Indicator;
use App\Modules\MonitoringEvaluation\Models\Milestone;
use App\Modules\MonitoringEvaluation\Models\PirRating;
use App\Modules\MonitoringEvaluation\Models\ReportedDisbursement;
use App\Modules\MonitoringEvaluation\Tracking\IndicatorFigures;
use App\Modules\MonitoringEvaluation\Tracking\Indicators;
use App\Modules\MonitoringEvaluation\Tracking\Milestones;
use App\Modules\MonitoringEvaluation\Tracking\PirRatings;
use App\Modules\MonitoringEvaluation\Tracking\ProjectCounties;
use App\Modules\MonitoringEvaluation\Tracking\ReportedDisbursements;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\County;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
| Who may change tracking data (steps 7a and 7b): the user journeys' access table
| says clerks, OFP approvers and the super admin on every project, and agency
| staff on their own projects; content editors never (D11). The account must
| be active and have two-factor. Every service checks this itself, whatever
| screen calls it.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-12-24 09:00:00');
    $this->project = Project::factory()->create(['gef_project_id' => '9708']);
    $this->clerk = trackingStaff(Role::DataClerk);
});

function trackingStaff(Role $role): User
{
    $user = User::factory()->withTwoFactor()->create();
    $user->assignRole($role->value);

    return $user;
}

/**
 * Tries every kind of change to the project's tracking data as the user.
 *
 * @return array<string, bool> whether each one was allowed
 */
function trackingChangesAllowed(User $user, Project $project, User $clerk): array
{
    $milestones = app(Milestones::class);
    $figures = app(ReportedDisbursements::class);
    $ratings = app(PirRatings::class);
    $milestone = $milestones->add($clerk, $project, 'Existing milestone', '2026-06-30');
    $figure = $figures->record($clerk, $project, '2026-06-30', '1000');
    $rating = $ratings->record($clerk, $project, 2025, PerformanceRating::Satisfactory, PerformanceRating::Satisfactory, RiskRating::Low);
    $indicators = app(Indicators::class);
    $results = app(IndicatorFigures::class);
    // Names are unique within a project, and a test may try every change more than once.
    $run = Indicator::query()->count();
    $indicator = $indicators->add($clerk, $project, "Existing indicator {$run}", 'Hectares', null, '1600');
    $result = $results->record($clerk, $indicator, '2026-06-30', '400');
    $doomed = $indicators->add($clerk, $project, "Doomed indicator {$run}", 'People');
    $county = County::query()->where('name', 'Nakuru')->sole();

    $attempts = [
        'add a milestone' => fn () => $milestones->add($user, $project, 'Survey', '2026-06-30'),
        'correct a milestone' => fn () => $milestones->edit($user, $milestone, 'Renamed', '2026-06-30'),
        'mark a milestone done' => fn () => $milestones->updateStatus($user, $milestone, MilestoneStatus::Done, '2026-07-01'),
        'remove a milestone' => fn () => $milestones->remove($user, $milestone),
        'record a figure' => fn () => $figures->record($user, $project, '2026-09-30', '2000'),
        'correct a figure' => fn () => $figures->change($user, $figure, '2026-06-30', '1500'),
        'remove a figure' => fn () => $figures->remove($user, $figure),
        'record ratings' => fn () => $ratings->record($user, $project, 2026, PerformanceRating::Satisfactory, PerformanceRating::Satisfactory, RiskRating::Low),
        'correct ratings' => fn () => $ratings->change($user, $rating, PerformanceRating::Unsatisfactory, PerformanceRating::Satisfactory, RiskRating::Low),
        'remove ratings' => fn () => $ratings->remove($user, $rating),
        'add an indicator' => fn () => $indicators->add($user, $project, "Trees planted {$run}", 'Trees'),
        'correct an indicator' => fn () => $indicators->edit($user, $indicator, "Existing indicator {$run}", 'Hectares', null, '2000'),
        'remove an indicator' => fn () => $indicators->remove($user, $doomed),
        'record an indicator figure' => fn () => $results->record($user, $indicator, '2026-09-30', '600'),
        'correct an indicator figure' => fn () => $results->change($user, $result, '2026-06-30', '450'),
        'remove an indicator figure' => fn () => $results->remove($user, $result),
        'choose counties' => fn () => app(ProjectCounties::class)->choose($user, $project, [$county->id]),
    ];

    $allowed = [];

    foreach ($attempts as $what => $attempt) {
        try {
            $attempt();
            $allowed[$what] = true;
        } catch (AuthorizationException) {
            $allowed[$what] = false;
        }
    }

    return $allowed;
}

it('lets each role change tracking data as the access table says', function (Role $role, bool $allowed) {
    $results = trackingChangesAllowed(trackingStaff($role), $this->project, $this->clerk);

    expect(array_unique(array_values($results)))->toBe([$allowed]);
})->with([
    'a data clerk' => [Role::DataClerk, true],
    'an OFP approver' => [Role::OfpApprover, true],
    'the super admin' => [Role::SuperAdmin, true],
    'agency staff not assigned to it' => [Role::AgencyStaff, false],
    'a content editor' => [Role::ContentEditor, false],
]);

it('lets agency staff change the projects they are assigned to, or that their agency implements', function () {
    $assigned = trackingStaff(Role::AgencyStaff);
    $this->project->assignedUsers()->attach($assigned);

    $agency = Agency::factory()->create();
    $byAgency = trackingStaff(Role::AgencyStaff);
    $byAgency->agencies()->attach($agency);
    $implemented = Project::factory()->implementedBy($agency)->create();

    expect(array_unique(array_values(trackingChangesAllowed($assigned, $this->project, $this->clerk))))->toBe([true])
        ->and(array_unique(array_values(trackingChangesAllowed($byAgency, $implemented, $this->clerk))))->toBe([true])
        ->and(array_unique(array_values(trackingChangesAllowed($byAgency, $this->project, $this->clerk))))->toBe([false]);
});

it('refuses a deactivated account, or one without two-factor', function (Closure $spoil) {
    $user = trackingStaff(Role::DataClerk);
    $spoil($user);

    expect(array_unique(array_values(trackingChangesAllowed($user->fresh(), $this->project, $this->clerk))))->toBe([false]);
})->with([
    'deactivated' => [fn (User $user) => $user->forceFill(['deactivated_at' => now()])->save()],
    'without two-factor' => [fn (User $user) => $user->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null])->save()],
]);

it('refuses someone who may see the project but not change its tracking data', function () {
    $reader = User::factory()->withTwoFactor()->create();
    $reader->givePermissionTo([Permission::ProjectsViewInternal->value, Permission::ProjectsAccessAll->value]);

    expect(array_unique(array_values(trackingChangesAllowed($reader, $this->project, $this->clerk))))->toBe([false])
        ->and(Milestone::query()->where('title', 'Survey')->exists())->toBeFalse()
        ->and(ReportedDisbursement::query()->where('as_of', '2026-09-30')->exists())->toBeFalse()
        ->and(PirRating::query()->where('pir_year', 2026)->exists())->toBeFalse()
        ->and(Indicator::query()->where('name', 'like', 'Trees planted%')->exists())->toBeFalse()
        ->and($this->project->counties()->exists())->toBeFalse();
});
