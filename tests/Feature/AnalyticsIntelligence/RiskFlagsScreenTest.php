<?php

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Filament\RiskFlagsRelationManager;
use App\Modules\AnalyticsIntelligence\Filament\Widgets\RiskFlagsTable;
use App\Modules\AnalyticsIntelligence\Filament\Widgets\UncheckedProjectsTable;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Enums\PerformanceRating;
use App\Modules\MonitoringEvaluation\Enums\RiskRating;
use App\Modules\MonitoringEvaluation\Tracking\Milestones;
use App\Modules\MonitoringEvaluation\Tracking\PirRatings;
use App\Modules\MonitoringEvaluation\Tracking\ReportedDisbursements;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages\ViewProject;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/*
| The risk flags on staff screens (step 10c): the open flags and the
| projects the flags can't check fully on the dashboard, and each project's
| flags, open and cleared, in a tab on its page. For OFP approvers and the
| super admin only.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel('admin');
    $this->clerk = riskScreenStaff(Role::DataClerk);
    $this->approver = riskScreenStaff(Role::OfpApprover);

    // 09:00 in Nairobi: past mid-term with nothing disbursed.
    $this->travelTo('2026-12-26 06:00:00');
    $this->lake = riskScreenProject('9708', 'Lake Victoria basin', '2023-07-01');

    // 10:00: a milestone gone by on a project not yet at mid-term.
    $this->travelTo('2026-12-26 07:00:00');
    $this->forest = riskScreenProject('4000', 'Mau forest', '2026-01-01');
    app(Milestones::class)->add($this->clerk, $this->forest, '<script>alert(1)</script>', '2026-12-01');

    // 11:00: a flag raised and cleared, then poor ratings.
    $this->travelTo('2026-12-26 08:00:00');
    $this->tana = riskScreenProject('5100', 'Tana river', '2020-01-01');
    $this->travelTo('2026-12-26 08:30:00');
    app(ReportedDisbursements::class)->record($this->clerk, $this->tana, '2026-09-30', '1000000');
    app(PirRatings::class)->record($this->clerk, $this->tana, 2026, PerformanceRating::Unsatisfactory, PerformanceRating::Satisfactory, RiskRating::High);

    // A completed project, never checked.
    $this->done = riskScreenProject('3000', 'Finished work', '2015-01-01', ProjectStage::Completed);

    // Checked again at 12:00.
    $this->travelTo('2026-12-26 09:00:00');
    $this->artisan('gef:risk-flags')->assertSuccessful();

    $this->actingAs($this->approver);
});

function riskScreenStaff(Role $role): User
{
    $user = User::factory()->withTwoFactor()->create();
    $user->assignRole($role->value);

    return $user;
}

/** Four years from its start, with a USD 1,000,000 grant and nothing disbursed. */
function riskScreenProject(string $gefId, string $title, string $start, ProjectStage $stage = ProjectStage::UnderImplementation): Project
{
    return Project::factory()->create([
        'gef_project_id' => $gefId,
        'gef_title' => $title,
        'gef_stage' => $stage,
        'gef_start_date' => $start,
        'gef_end_date' => (string) ((int) substr($start, 0, 4) + 4).substr($start, 4),
        'gef_grant_usd' => '1000000.00',
    ]);
}

it('shows approvers the open flags, newest first, each saying why and opening its project', function () {
    Livewire::test(RiskFlagsTable::class)
        ->assertSee('Risk flags')
        ->assertSee('nobody dismisses one')
        ->assertSeeInOrder([
            'GEF 5100', 'Tana river', 'PIR ratings of MU or worse', 'development objective Unsatisfactory (U)', '26 Dec 2026, 11:30', 'Still there on 26 Dec 2026, 12:00',
            'GEF 4000', 'Mau forest', 'Delayed milestones', '1 milestone is behind', '26 Dec 2026, 10:00',
            'GEF 9708', 'Lake Victoria basin', 'Low disbursement at mid-term', 'Past mid-term', '26 Dec 2026, 09:00',
        ])
        // Cleared, so only on its project's page.
        ->assertDontSee('The agency reports USD 1,000,000.00')
        ->assertDontSee('Finished work')
        ->assertSeeHtml(e(ProjectResource::getUrl('view', ['record' => $this->lake])))
        ->filterTable('rule', 'low_disbursement')
        ->assertSee('Lake Victoria basin')
        ->assertDontSee('Mau forest')
        ->assertDontSee('Tana river');
});

it('lists the projects under implementation the flags can’t check fully, and what each lacks', function () {
    Livewire::test(UncheckedProjectsTable::class)
        ->assertSee('Projects the flags can’t check fully')
        ->assertSeeInOrder(['GEF 9708', 'Lake Victoria basin', 'No milestones; no PIR ratings.', 'GEF 4000', 'Mau forest', 'No PIR ratings.', 'GEF 5100', 'Tana river', 'No milestones.'])
        ->assertDontSee('Finished work')
        ->assertSeeHtml(e(ProjectResource::getUrl('view', ['record' => $this->forest])));
});

it('shows a project’s flags on its page, open first, with when and why each was raised and cleared', function () {
    Livewire::test(RiskFlagsRelationManager::class, ['ownerRecord' => $this->tana, 'pageClass' => ViewProject::class])
        ->assertSee('Risk flags')
        ->assertSee('Can’t check fully: no milestones.')
        ->assertSeeInOrder([
            'PIR ratings of MU or worse', 'development objective Unsatisfactory (U)', '26 Dec 2026, 11:30', 'Open',
            'Low disbursement at mid-term', 'Past mid-term', '26 Dec 2026, 11:00', '26 Dec 2026, 11:30', 'The agency reports USD 1,000,000.00 disbursed by 30 Sep 2026: 100.0% of the USD 1,000,000.00 grant, past mid-term.',
        ]);

    expect(RiskFlagsRelationManager::getBadge($this->tana, ViewProject::class))->toBe('1')
        ->and(RiskFlagsRelationManager::getBadge($this->done, ViewProject::class))->toBeNull()
        ->and(RiskFlagsRelationManager::getBadgeColor($this->tana, ViewProject::class))->toBe('danger');
});

it('lets nobody add, change or dismiss a flag', function () {
    $tab = Livewire::test(RiskFlagsRelationManager::class, ['ownerRecord' => $this->lake, 'pageClass' => ViewProject::class]);

    expect($tab->instance()->isReadOnly())->toBeTrue()
        ->and($tab->instance()->getTable()->getHeaderActions())->toBe([])
        ->and($tab->instance()->getTable()->getRecordActions())->toBe([])
        ->and($tab->instance()->getTable()->getToolbarActions())->toBe([]);
});

it('says when a project has no flags', function () {
    Livewire::test(RiskFlagsRelationManager::class, ['ownerRecord' => $this->done, 'pageClass' => ViewProject::class])
        ->assertSee('No risk flags')
        ->assertDontSee('Can’t check fully');
});

it('shows what staff typed as text, never as HTML', function () {
    Livewire::test(RiskFlagsTable::class)
        ->assertSee('“<script>alert(1)</script>”')
        ->assertDontSeeHtml('<script>alert(1)</script>');

    Livewire::test(RiskFlagsRelationManager::class, ['ownerRecord' => $this->forest, 'pageClass' => ViewProject::class])
        ->assertSee('“<script>alert(1)</script>”')
        ->assertDontSeeHtml('<script>alert(1)</script>');
});

it('shows the flags to the super admin too', function () {
    $admin = riskScreenStaff(Role::SuperAdmin);
    $this->actingAs($admin);

    Livewire::test(RiskFlagsTable::class)->assertSee('Lake Victoria basin');
    Livewire::test(UncheckedProjectsTable::class)->assertSee('Lake Victoria basin');

    expect(RiskFlagsRelationManager::canViewForRecord($this->lake, ViewProject::class))->toBeTrue();
});

it('refuses the flags to every other role', function (Role $role) {
    $this->actingAs(riskScreenStaff($role));

    expect(RiskFlagsTable::canView())->toBeFalse()
        ->and(UncheckedProjectsTable::canView())->toBeFalse()
        ->and(RiskFlagsRelationManager::canViewForRecord($this->lake, ViewProject::class))->toBeFalse();

    Livewire::test(RiskFlagsTable::class)->assertForbidden();
    Livewire::test(UncheckedProjectsTable::class)->assertForbidden();
})->with([
    'a data clerk' => [Role::DataClerk],
    'agency staff' => [Role::AgencyStaff],
    'a content editor' => [Role::ContentEditor],
]);

it('shows an approver only the projects they may reach', function () {
    RoleModel::findByName(Role::OfpApprover->value)->revokePermissionTo(Permission::ProjectsAccessAll->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->forest->assignedUsers()->attach($this->approver);

    Livewire::test(RiskFlagsTable::class)
        ->assertSee('Mau forest')
        ->assertDontSee('Lake Victoria basin')
        ->assertDontSee('Tana river');
    Livewire::test(UncheckedProjectsTable::class)
        ->assertSee('Mau forest')
        ->assertDontSee('Lake Victoria basin');

    expect(RiskFlagsRelationManager::canViewForRecord($this->forest, ViewProject::class))->toBeTrue()
        ->and(RiskFlagsRelationManager::canViewForRecord($this->lake, ViewProject::class))->toBeFalse();
});

it('puts the flags on the dashboard and the project’s page for approvers only', function () {
    $this->get('/admin')->assertOk()->assertSeeLivewire(RiskFlagsTable::class)->assertSeeLivewire(UncheckedProjectsTable::class);
    $this->get(ProjectResource::getUrl('view', ['record' => $this->lake]))->assertOk()->assertSee('Risk flags');

    $this->actingAs($this->clerk);

    $this->get('/admin')->assertOk()->assertDontSeeLivewire(RiskFlagsTable::class)->assertDontSeeLivewire(UncheckedProjectsTable::class);
    $this->get(ProjectResource::getUrl('view', ['record' => $this->lake]))->assertOk()->assertDontSee('Risk flags');
});
