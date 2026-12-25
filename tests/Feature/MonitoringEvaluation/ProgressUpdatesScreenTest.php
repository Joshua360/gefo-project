<?php

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\Pages\ListApprovals;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\Pages\ViewApproval;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Enums\MilestoneStatus;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\ProgressUpdatesRelationManager;
use App\Modules\MonitoringEvaluation\Models\Milestone;
use App\Modules\MonitoringEvaluation\Models\ProgressUpdate;
use App\Modules\MonitoringEvaluation\Progress\ProgressUpdateApproval;
use App\Modules\MonitoringEvaluation\Tracking\Milestones;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages\ViewProject;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Providers\ProjectPortfolioServiceProvider;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| The screens for public progress updates (step 9c): the Progress updates
| tab on a project's page, where staff who track it write one and approvers
| take one off the public site; the update in Approvals; and the public
| project page once it is approved.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel('admin');
    // 12:00 in Nairobi.
    $this->travelTo('2026-12-24 09:00:00');
    $this->clerk = progressScreenStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->approver = progressScreenStaff(Role::OfpApprover, 'Achieng Approver');
    $this->project = Project::factory()->published()->create(['gef_project_id' => '9708', 'gef_title' => 'Mercury-free health care']);
    $this->workshop = progressScreenMilestone($this, 'Inception workshop held', '2026-02-10');
    $this->training = progressScreenMilestone($this, 'Water committees trained', null);
    $this->actingAs($this->clerk);
});

function progressScreenStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

function progressScreenMilestone(object $test, string $title, ?string $doneOn): Milestone
{
    $milestone = app(Milestones::class)->add($test->clerk, $test->project, $title, '2026-03-31');

    return $doneOn === null ? $milestone : app(Milestones::class)->updateStatus($test->clerk, $milestone, MilestoneStatus::Done, $doneOn);
}

function progressScreenTab(object $test): Testable
{
    return Livewire::test(ProgressUpdatesRelationManager::class, ['ownerRecord' => $test->project->fresh(), 'pageClass' => ViewProject::class]);
}

function progressScreenSend(object $test): ApprovalItem
{
    return app(Approvals::class)->submit($test->clerk, ProgressUpdateApproval::KEY, $test->project, null, [
        'period_start' => '2026-01-01',
        'period_end' => '2026-06-30',
        'status' => 'on_track',
        'summary' => 'Twelve clinics stopped using mercury thermometers.',
        'milestones' => [(string) $test->workshop->id],
    ]);
}

function progressScreenApprove(object $test, ApprovalItem $item): void
{
    app(Approvals::class)->take($test->approver, $item);
    app(Approvals::class)->approve($test->approver, $item);
}

it('writes an update on the project’s page, choosing from the milestones marked done, and sends it to Approvals', function () {
    $write = TestAction::make('writeProgressUpdate')->table();

    progressScreenTab($this)
        ->assertSee('No progress updates yet')
        ->assertActionVisible($write)
        ->assertActionHidden(TestAction::make('openProgressApproval')->table())
        ->mountAction($write)
        ->assertMountedActionModalSee('Inception workshop held (done 10 Feb 2026)')
        ->assertMountedActionModalDontSee('Water committees trained')
        ->setActionData(['period_start' => '2026-01-01', 'period_end' => '2026-06-30', 'summary' => ''])
        ->callMountedAction()
        ->assertHasFormErrors(['summary' => 'required'])
        ->setActionData(['status' => 'some_delays', 'summary' => 'Twelve clinics stopped using mercury.', 'milestones' => [(string) $this->workshop->id], 'note' => 'From the half-year report.'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Progress update sent. The public page shows it once an approver approves it.')
        ->assertActionHidden($write)
        ->assertActionVisible(TestAction::make('openProgressApproval')->table());

    $item = ApprovalItem::query()->sole();

    expect($item->kind)->toBe('progress_update')
        ->and($item->latestRevision->note)->toBe('From the half-year report.')
        ->and($item->latestRevision->snapshot['milestones'])->toBe([['id' => $this->workshop->id, 'title' => 'Inception workshop held', 'done_on' => '2026-02-10']])
        ->and(ProgressUpdate::query()->exists())->toBeFalse();
});

it('shows a refused update and keeps the window open', function () {
    $write = TestAction::make('writeProgressUpdate')->table();

    progressScreenTab($this)
        ->callAction($write, data: ['period_start' => '2026-06-01', 'period_end' => '2026-05-31', 'summary' => 'Backwards.'])
        ->assertNotified('The period must end on or after the day it starts. Nothing was changed.')
        ->assertActionMounted($write);

    expect(ApprovalItem::query()->exists())->toBeFalse();
});

it('lets the approver compare and approve it, and the public project page shows it', function () {
    $item = progressScreenSend($this);
    $this->actingAs($this->approver);

    Livewire::test(ListApprovals::class)->assertSee('Progress update, January to June 2026');

    Livewire::test(ViewApproval::class, ['record' => $item->getRouteKey()])
        ->assertSee('Milestones reached')
        ->assertSee('Twelve clinics stopped using mercury thermometers.')
        ->callAction('take')
        ->mountAction('approve')
        ->assertMountedActionModalSee('GEF 9708’s public page shows this update under Progress at once, and the project’s implementation status becomes “On track”.')
        ->callMountedAction()
        ->assertNotified('Approved.');

    progressScreenTab($this)
        ->assertCanSeeTableRecords([ProgressUpdate::query()->sole()])
        ->assertSee('January to June 2026')
        ->assertSee('Shown')
        ->assertSee('Achieng Approver');

    // Joshua's public pages read the database here, not his sample data.
    config(['gef_portfolio.public_data_source' => 'database']);
    (new ProjectPortfolioServiceProvider(app()))->register();

    $this->get('/portal/projects/9708')->assertOk()
        ->assertSee('January to June 2026')
        ->assertSee('Twelve clinics stopped using mercury thermometers.')
        ->assertSee('Inception workshop held')
        ->assertSee('On track');
    $this->get('/portal/projects?status=On+track')->assertOk()->assertSee('Mercury-free health care');
    $this->get('/portal/projects?status=Off+track')->assertOk()->assertDontSee('Mercury-free health care');
});

it('sends a returned update again from Approvals, with its form filled in', function () {
    $item = progressScreenSend($this);
    app(Approvals::class)->take($this->approver, $item);
    app(Approvals::class)->returnForChanges($this->approver, $item, 'Say how many clinics remain.');
    // Done when it was sent, but not any more: the form leaves it out.
    app(Milestones::class)->updateStatus($this->clerk, $this->workshop, MilestoneStatus::Planned);

    progressScreenTab($this)->assertActionVisible(TestAction::make('openProgressApproval')->table());

    Livewire::test(ViewApproval::class, ['record' => $item->getRouteKey()])
        ->mountAction('resubmit')
        ->assertActionDataSet([
            'period_start' => '2026-01-01',
            'period_end' => '2026-06-30',
            'status' => 'on_track',
            'summary' => 'Twelve clinics stopped using mercury thermometers.',
            'milestones' => [],
        ])
        ->setActionData(['summary' => 'Twelve clinics stopped using mercury thermometers; eight remain.'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Sent again. It waits for an approver.');

    expect($item->fresh()->latestRevision->snapshot['summary'])->toBe('Twelve clinics stopped using mercury thermometers; eight remain.');
});

it('lets anyone who reaches the project read an update, and approvers take it off the public site', function () {
    progressScreenApprove($this, progressScreenSend($this));
    $update = ProgressUpdate::query()->sole();
    $takeOff = TestAction::make('takeOffProgressUpdate')->table($update);

    progressScreenTab($this)
        ->assertActionHidden($takeOff)
        ->mountAction(TestAction::make('readProgressUpdate')->table($update))
        ->assertMountedActionModalSee('Twelve clinics stopped using mercury thermometers.')
        ->assertMountedActionModalSee('Written by Wanjiru Clerk');

    $this->actingAs($this->approver);

    progressScreenTab($this)
        ->assertActionVisible($takeOff)
        ->callAction($takeOff, data: ['reason' => ''])
        ->assertHasFormErrors(['reason' => 'required'])
        ->setActionData(['reason' => 'It names a clinic that asked not to be named.'])
        ->callMountedAction()
        ->assertNotified('Taken off the public site.');

    expect($update->fresh()->isOnPublicSite())->toBeFalse();

    progressScreenTab($this)
        ->assertSee('Taken off')
        ->assertActionHidden($takeOff);
});

it('shows the tab only to those who may see the project’s internal page', function () {
    $agencyStaff = progressScreenStaff(Role::AgencyStaff);
    $editor = progressScreenStaff(Role::ContentEditor);

    $this->actingAs($editor);
    expect(ProgressUpdatesRelationManager::canViewForRecord($this->project, ViewProject::class))->toBeFalse();

    $this->actingAs($agencyStaff);
    expect(ProgressUpdatesRelationManager::canViewForRecord($this->project, ViewProject::class))->toBeFalse();

    $this->project->assignedUsers()->attach($agencyStaff);
    expect(ProgressUpdatesRelationManager::canViewForRecord($this->project, ViewProject::class))->toBeTrue();

    progressScreenTab($this)->assertActionVisible(TestAction::make('writeProgressUpdate')->table());
});
