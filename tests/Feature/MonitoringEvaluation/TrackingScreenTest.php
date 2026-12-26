<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Enums\MilestoneStatus;
use App\Modules\MonitoringEvaluation\Enums\PerformanceRating;
use App\Modules\MonitoringEvaluation\Enums\RiskRating;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\GefDisbursementsRelationManager;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\MilestonesRelationManager;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\PirRatingsRelationManager;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\ReportedDisbursementsRelationManager;
use App\Modules\MonitoringEvaluation\Models\Milestone;
use App\Modules\MonitoringEvaluation\Models\PirRating;
use App\Modules\MonitoringEvaluation\Models\ReportedDisbursement;
use App\Modules\MonitoringEvaluation\Tracking\Milestones;
use App\Modules\MonitoringEvaluation\Tracking\PirRatings;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages\ViewProject;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

/*
| The tracking tables on a project's page (step 7a): milestones, the
| agency's disbursement figures beside GEF's payments, and PIR ratings.
| Whoever may see the project's internal page reads them; staff who may
| change its tracking data change them there.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    Filament::setCurrentPanel('admin');
    $this->travelTo('2026-12-24 09:00:00');
    FakeGefHosts::install();
    app(GefSync::class)->run(SyncTrigger::Console);

    $this->clerk = trackingScreenStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->actingAs($this->clerk);
    $this->mercury = trackedOnScreen('9708');
});

function trackingScreenStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

function trackedOnScreen(string $gefProjectId): Project
{
    return Project::query()->where('gef_project_id', $gefProjectId)->sole();
}

/** @param  class-string  $table */
function trackingTable(string $table, Project $project): Testable
{
    return Livewire::test($table, ['ownerRecord' => $project, 'pageClass' => ViewProject::class]);
}

it("shows the tracking tables under a project's details, GEF's figures in the same tab as the agency's", function () {
    Livewire::test(ViewProject::class, ['record' => $this->mercury->getRouteKey()])
        ->assertSuccessful()
        ->assertSeeInOrder(['Milestones', 'Progress updates', 'Disbursement', 'Results', 'PIR ratings', 'Counties']);

    expect(array_map(
        fn ($manager): string|array => is_string($manager) ? class_basename($manager) : array_map(class_basename(...), $manager->getManagers()),
        ProjectResource::getRelations(),
    ))->toBe([
        'MilestonesRelationManager',
        'ProgressUpdatesRelationManager',
        ['ReportedDisbursementsRelationManager', 'GefDisbursementsRelationManager'],
        ['IndicatorsRelationManager', 'IndicatorFiguresRelationManager', 'GefResultsRelationManager'],
        'PirRatingsRelationManager',
        'CountiesRelationManager',
        'RiskFlagsRelationManager',
        'UpdateRequestsRelationManager',
    ]);
});

it('shows the tables only to those who may see the project’s internal page', function () {
    $tables = [MilestonesRelationManager::class, ReportedDisbursementsRelationManager::class, GefDisbursementsRelationManager::class, PirRatingsRelationManager::class];
    $agencyStaff = trackingScreenStaff(Role::AgencyStaff);
    $editor = trackingScreenStaff(Role::ContentEditor);

    foreach ($tables as $table) {
        $this->actingAs($this->clerk);
        expect($table::canViewForRecord($this->mercury, ViewProject::class))->toBeTrue();

        $this->actingAs($agencyStaff);
        expect($table::canViewForRecord($this->mercury, ViewProject::class))->toBeFalse();

        $this->actingAs($editor);
        expect($table::canViewForRecord($this->mercury, ViewProject::class))->toBeFalse();
    }

    $this->mercury->assignedUsers()->attach($agencyStaff);
    $this->actingAs($agencyStaff);
    expect(MilestonesRelationManager::canViewForRecord($this->mercury, ViewProject::class))->toBeTrue();
});

it('adds a milestone and marks it delayed from the page', function () {
    trackingTable(MilestonesRelationManager::class, $this->mercury)
        ->callAction(TestAction::make('addMilestone')->table(), data: ['title' => 'Mercury-free clinics in Vihiga', 'planned_on' => '2026-06-30'])
        ->assertHasNoFormErrors()
        ->assertNotified('Milestone added.');

    $milestone = Milestone::query()->sole();

    trackingTable(MilestonesRelationManager::class, $this->mercury)
        ->assertCanSeeTableRecords([$milestone])
        ->assertSee('Late')
        ->callAction(TestAction::make('updateStatus')->table($milestone), data: ['status' => 'delayed', 'date' => '2027-03-31', 'reason' => 'Supplier delays.'])
        ->assertHasNoFormErrors()
        ->assertNotified('Milestone updated.');

    expect($milestone->fresh())
        ->status->toBe(MilestoneStatus::Delayed)
        ->revised_on->toBe('2027-03-31')
        ->updated_by->toBe($this->clerk->id);

    trackingTable(MilestonesRelationManager::class, $this->mercury)
        ->assertSee('31 Mar 2027')
        ->assertSee('Supplier delays.')
        ->assertDontSee('Late');
});

it('asks for the reason before saving a delay, and shows a refusal without saving', function () {
    $milestone = app(Milestones::class)->add($this->clerk, $this->mercury, 'Baseline survey', '2026-06-30');

    trackingTable(MilestonesRelationManager::class, $this->mercury)
        ->callAction(TestAction::make('updateStatus')->table($milestone), data: ['status' => 'delayed', 'date' => '2026-09-30', 'reason' => ''])
        ->assertHasFormErrors(['reason' => 'required']);

    trackingTable(MilestonesRelationManager::class, $this->mercury)
        ->callAction(TestAction::make('updateStatus')->table($milestone), data: ['status' => 'delayed', 'date' => '2026-05-31', 'reason' => 'Rains.'])
        ->assertNotified('The new date must be after the planned date, 30 Jun 2026. Nothing was changed.');

    expect($milestone->fresh()->status)->toBe(MilestoneStatus::Planned);
});

it('corrects and removes a milestone from the page', function () {
    $milestone = app(Milestones::class)->add($this->clerk, $this->mercury, 'Baseline survy', '2026-06-30');

    trackingTable(MilestonesRelationManager::class, $this->mercury)
        ->callAction(TestAction::make('editMilestone')->table($milestone), data: ['title' => 'Baseline survey', 'planned_on' => '2026-07-31'])
        ->assertNotified('Milestone corrected.');

    expect($milestone->fresh())->title->toBe('Baseline survey')->planned_on->toBe('2026-07-31');

    trackingTable(MilestonesRelationManager::class, $this->mercury)
        ->callAction(TestAction::make('removeMilestone')->table($milestone))
        ->assertNotified('Milestone removed.');

    expect(Milestone::query()->exists())->toBeFalse();
});

it("sums up GEF's payments beside the agency's figures", function () {
    trackingTable(ReportedDisbursementsRelationManager::class, $this->mercury)
        ->assertSee('GEF’s payments so far: USD 2,577,591.00 in 5 payments, 61.4% of the USD 4,200,000.00 grant; the latest on 5 Sep 2025.')
        ->assertSee('No figures from the agency yet')
        ->callAction(TestAction::make('recordDisbursement')->table(), data: ['as_of' => '2024-12-31', 'cumulative_usd' => '1,900,000', 'note' => 'UNEP report, Q4 2024'])
        ->assertHasNoFormErrors()
        ->assertNotified('Figure recorded.');

    $figure = ReportedDisbursement::query()->sole();

    trackingTable(ReportedDisbursementsRelationManager::class, $this->mercury)
        ->assertCanSeeTableRecords([$figure])
        ->assertSee('USD 1,900,000.00')
        ->assertSee('45.2%')
        // GEF's payments up to 31 Dec 2024: the first four.
        ->assertSee('USD 1,872,200.00')
        ->assertSee('Wanjiru Clerk');
});

it('refuses a figure for a date that has one, and corrects or removes a figure', function () {
    trackingTable(ReportedDisbursementsRelationManager::class, $this->mercury)
        ->callAction(TestAction::make('recordDisbursement')->table(), data: ['as_of' => '2024-12-31', 'cumulative_usd' => '1900000']);
    $figure = ReportedDisbursement::query()->sole();

    trackingTable(ReportedDisbursementsRelationManager::class, $this->mercury)
        ->callAction(TestAction::make('recordDisbursement')->table(), data: ['as_of' => '2024-12-31', 'cumulative_usd' => '2000000'])
        ->assertNotified('There is a figure for 31 Dec 2024 already. Change that one instead. Nothing was changed.');

    trackingTable(ReportedDisbursementsRelationManager::class, $this->mercury)
        ->callAction(TestAction::make('recordDisbursement')->table(), data: ['as_of' => '2024-12-30', 'cumulative_usd' => 'two million'])
        ->assertHasFormErrors(['cumulative_usd' => 'regex']);

    trackingTable(ReportedDisbursementsRelationManager::class, $this->mercury)
        ->callAction(TestAction::make('changeDisbursement')->table($figure), data: ['as_of' => '2024-12-31', 'cumulative_usd' => '1950000'])
        ->assertNotified('Figure corrected.');

    expect(ReportedDisbursement::query()->sole()->cumulative_usd)->toBe('1950000.00');

    trackingTable(ReportedDisbursementsRelationManager::class, $this->mercury)
        ->callAction(TestAction::make('removeDisbursement')->table($figure))
        ->assertNotified('Figure removed.');

    expect(ReportedDisbursement::query()->exists())->toBeFalse();
});

it("lists GEF's payments with the running total, reversals included, and changes nothing", function () {
    $nutrition = trackedOnScreen('3808');

    trackingTable(GefDisbursementsRelationManager::class, $nutrition)
        ->assertSee('USD 4,995,000.00')
        ->assertSee('USD -2,339,893.00')
        ->assertSee('USD 2,655,107.00')
        ->assertSee('USD 5,520,225.00')
        ->assertSee('GEF data as of 20 Oct 2026')
        ->assertSee('Kenya’s share is 5.6012%.');

    trackingTable(ReportedDisbursementsRelationManager::class, trackedOnScreen('18'))
        ->assertSee('GEF’s files list no payments for this project yet.');
});

it('records PIR ratings for years that have ended and are not rated yet', function () {
    app(PirRatings::class)->record($this->clerk, $this->mercury, 2025, PerformanceRating::Satisfactory, PerformanceRating::Satisfactory, RiskRating::Low);

    trackingTable(PirRatingsRelationManager::class, $this->mercury)
        ->mountAction(TestAction::make('recordRatings')->table())
        ->assertFormFieldExists('pir_year', function ($field): bool {
            $years = array_keys($field->getOptions());

            // GEF approved 9708 in 2018; 2025 is rated already, and 2027 hasn't ended.
            return $years === [2026, 2024, 2023, 2022, 2021, 2020, 2019, 2018];
        })
        ->fillForm(['pir_year' => '2026', 'objective_rating' => 'MS', 'progress_rating' => 'MU', 'risk_rating' => 'S', 'note' => 'Procurement delays.'])
        ->callMountedAction()
        ->assertNotified('Ratings recorded.');

    $ratings = PirRating::query()->where('pir_year', 2026)->sole();

    trackingTable(PirRatingsRelationManager::class, $this->mercury)
        ->assertCanSeeTableRecords([$ratings])
        ->assertSee('PIR 2026 (July 2025 to June 2026)')
        ->assertSee('Moderately unsatisfactory (MU)')
        ->assertSee('Substantial')
        ->callAction(TestAction::make('changeRatings')->table($ratings), data: ['objective_rating' => 'S', 'progress_rating' => 'MS', 'risk_rating' => 'M'])
        ->assertNotified('Ratings corrected.');

    expect($ratings->fresh())
        ->objective_rating->toBe(PerformanceRating::Satisfactory)
        ->risk_rating->toBe(RiskRating::Moderate);
});

it('refuses a rating that is not on the scale, even if the form is bypassed', function () {
    trackingTable(PirRatingsRelationManager::class, $this->mercury)
        ->callAction(TestAction::make('recordRatings')->table(), data: ['pir_year' => '2026', 'objective_rating' => 'XX', 'progress_rating' => 'S', 'risk_rating' => 'L'])
        ->assertHasFormErrors(['objective_rating']);

    expect(PirRating::query()->exists())->toBeFalse();
});

it('shows the tables without their buttons to someone who may only read them', function () {
    $milestone = app(Milestones::class)->add($this->clerk, $this->mercury, 'Baseline survey', '2026-06-30');
    $reader = User::factory()->withTwoFactor()->create();
    $reader->givePermissionTo([Permission::ProjectsViewInternal->value, Permission::ProjectsAccessAll->value]);
    $this->actingAs($reader);

    trackingTable(MilestonesRelationManager::class, $this->mercury)
        ->assertCanSeeTableRecords([$milestone])
        ->assertActionHidden(TestAction::make('addMilestone')->table())
        ->assertActionHidden(TestAction::make('updateStatus')->table($milestone))
        ->assertActionHidden(TestAction::make('editMilestone')->table($milestone))
        ->assertActionHidden(TestAction::make('removeMilestone')->table($milestone));

    trackingTable(ReportedDisbursementsRelationManager::class, $this->mercury)
        ->assertActionHidden(TestAction::make('recordDisbursement')->table());

    trackingTable(PirRatingsRelationManager::class, $this->mercury)
        ->assertActionHidden(TestAction::make('recordRatings')->table());
});

it('lets agency staff track the projects they reach', function () {
    $agencyStaff = trackingScreenStaff(Role::AgencyStaff, 'Otieno Agency');
    $this->mercury->assignedUsers()->attach($agencyStaff);
    $this->actingAs($agencyStaff);

    trackingTable(MilestonesRelationManager::class, $this->mercury)
        ->assertActionVisible(TestAction::make('addMilestone')->table())
        ->callAction(TestAction::make('addMilestone')->table(), data: ['title' => 'Inception workshop', 'planned_on' => '2026-03-31'])
        ->assertNotified('Milestone added.');

    expect(Milestone::query()->sole()->created_by)->toBe($agencyStaff->id);
});
