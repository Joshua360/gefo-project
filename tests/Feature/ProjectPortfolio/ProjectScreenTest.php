<?php

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages\ListProjects;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages\ViewProject;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\Review\FieldDecisions;
use App\Modules\ProjectPortfolio\GefSync\Review\ProjectDecisions;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Cycle;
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
| The Projects screen (step 6c): every project a user reaches, drafts
| included, with what waits in the review queue. Clerks send a draft for
| approval and an approver publishes it from Approvals (step 9a); approvers
| and the super admin take a project off the public site, with a reason.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    Filament::setCurrentPanel('admin');
    $this->travelTo('2026-10-25 09:00:00');
    $this->hosts = FakeGefHosts::install();
    $this->clerk = projectsStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->approver = projectsStaff(Role::OfpApprover, 'Achieng Approver');
    $this->actingAs($this->approver);

    app(GefSync::class)->run(SyncTrigger::Console);
});

function projectsStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

function projectsList(): Testable
{
    return Livewire::test(ListProjects::class);
}

function projectDetails(Project $project): Testable
{
    return Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()]);
}

function projectOnScreen(string $gefProjectId): Project
{
    return Project::query()->where('gef_project_id', $gefProjectId)->sole();
}

/** A clerk confirms the new project, so nothing about it waits. */
function confirmOnScreen(User $clerk, string $gefProjectId): Project
{
    $project = projectOnScreen($gefProjectId);
    $item = $project->openReviewItems()->sole();
    app(ProjectDecisions::class)->confirmNewProject($clerk, $item, $project->cycle, ['Biodiversity'], 'On the master list.');

    return projectOnScreen($gefProjectId);
}

it('opens for clerks, agency staff, OFP approvers and the super admin, and not content editors', function (Role $role, int $status) {
    $this->actingAs(projectsStaff($role))->get('/admin/projects')->assertStatus($status);
})->with([
    'data clerk' => [Role::DataClerk, 200],
    'agency staff' => [Role::AgencyStaff, 200],
    'OFP approver' => [Role::OfpApprover, 200],
    'super admin' => [Role::SuperAdmin, 200],
    'content editor' => [Role::ContentEditor, 403],
]);

it('sends people who are signed out to the login', function () {
    auth()->logout();

    $this->get('/admin/projects')->assertRedirect('/admin/login');
});

it('lists every project in GEF ID order, drafts included, with what waits', function () {
    $projects = Project::query()->get()->sortBy(fn (Project $project): int => (int) $project->gef_project_id)->values();

    expect($projects->pluck('gef_project_id')->all())->toBe(['18', '2123', '3371', '3514', '3808', '4549', '9071', '9674', '9708', '10201', '10589', '11153', '11636']);

    projectsList()
        ->set('tableRecordsPerPage', 25)
        ->assertCanSeeTableRecords($projects, inOrder: true)
        ->assertSee('Lewa Wildlife Conservancy')
        ->assertSee('GEF-2')
        ->assertSee('From GEF’s project database')
        ->assertSee('Completed')
        ->assertSee('WB')
        ->assertSee('Draft')
        ->assertSee('1 item waits');
});

it('shows agency staff only the projects they reach', function () {
    $officer = projectsStaff(Role::AgencyStaff);
    projectOnScreen('9708')->assignedUsers()->attach($officer);
    $this->actingAs($officer);

    projectsList()
        ->assertCanSeeTableRecords([projectOnScreen('9708')])
        ->assertCanNotSeeTableRecords([projectOnScreen('18')]);

    $this->get('/admin/projects/'.projectOnScreen('9708')->id)->assertOk();
    $this->get('/admin/projects/'.projectOnScreen('18')->id)->assertNotFound();
});

it('filters by public site, cycle, agency, review queue and source, and searches titles and IDs', function () {
    confirmOnScreen($this->clerk, '18');
    $lewa = projectOnScreen('18');
    $lewa->forceFill(['visibility' => ProjectVisibility::Published, 'published_at' => now()])->save();
    $naivasha = projectOnScreen('10589');
    $manual = Project::factory()->create(['gef_project_id' => '99999', 'source' => 'manual', 'gef_title' => 'Entered by hand']);

    projectsList()
        ->filterTable('visibility', 'published')
        ->assertCanSeeTableRecords([$lewa])
        ->assertCanNotSeeTableRecords([$naivasha]);

    expect($lewa->cycle?->code)->toBe('GEF-2')
        ->and($naivasha->cycle_id)->not->toBe($lewa->cycle_id);

    projectsList()
        ->filterTable('cycle_id', Cycle::query()->where('code', 'GEF-2')->value('id'))
        ->assertCanSeeTableRecords([$lewa])
        ->assertCanNotSeeTableRecords([$naivasha]);

    expect($naivasha->implementingAgencies->pluck('code')->all())->not->toBeEmpty()->not->toContain('WB');

    projectsList()
        ->filterTable('agency', Agency::query()->where('code', 'WB')->value('id'))
        ->assertCanSeeTableRecords([$lewa])
        ->assertCanNotSeeTableRecords([$naivasha, $manual]);

    projectsList()
        ->filterTable('review', 'clear')
        ->assertCanSeeTableRecords([$lewa, $manual])
        ->assertCanNotSeeTableRecords([$naivasha]);

    projectsList()
        ->filterTable('review', 'waiting')
        ->assertCanSeeTableRecords([$naivasha])
        ->assertCanNotSeeTableRecords([$lewa]);

    projectsList()
        ->filterTable('source', 'manual')
        ->assertCanSeeTableRecords([$manual])
        ->assertCanNotSeeTableRecords([$lewa]);

    projectsList()
        ->searchTable('lewa')
        ->assertCanSeeTableRecords([$lewa])
        ->assertCanNotSeeTableRecords([$naivasha]);

    projectsList()
        ->searchTable('10589')
        ->assertCanSeeTableRecords([$naivasha])
        ->assertCanNotSeeTableRecords([$lewa]);
});

it('filters by how a project counts in Kenya’s totals, and says so on its page (step 3e)', function () {
    // GEF's fixtures have no regional project without Kenya's share, so one is added.
    $apart = Project::factory()->create(['gef_project_id' => '99998', 'gef_scope' => ProjectScope::Regional, 'gef_kenya_share_percent' => null]);
    $globalApart = Project::factory()->create(['gef_project_id' => '99997', 'gef_scope' => ProjectScope::Global, 'gef_kenya_share_percent' => null]);
    $lewa = projectOnScreen('18');
    $shared = projectOnScreen('2123');
    $programme = projectOnScreen('10201');

    projectsList()
        ->set('tableRecordsPerPage', 25)
        ->filterTable('counts', 'by_share')
        ->assertCanSeeTableRecords([$shared, projectOnScreen('3514'), projectOnScreen('3808')])
        ->assertCanNotSeeTableRecords([$lewa, $apart, $programme])
        ->filterTable('counts', 'apart')
        ->assertCanSeeTableRecords([$apart, $globalApart])
        ->assertCanNotSeeTableRecords([$lewa, $shared, $programme])
        ->filterTable('counts', 'programme')
        ->assertCanSeeTableRecords([$programme, projectOnScreen('9071')])
        ->assertCanNotSeeTableRecords([$lewa, $shared, $apart])
        // Only GEF's database lists 11636 and 4549 ("Regional, Kenya"): national, in full.
        ->filterTable('counts', 'in_full')
        ->assertCanSeeTableRecords([$lewa, projectOnScreen('11636'), projectOnScreen('4549')])
        ->assertCanNotSeeTableRecords([$shared, $apart, $programme]);

    projectDetails($lewa)->assertSee('In Kenya’s totals')->assertSee('In full, as a national project.');
    projectDetails($shared)->assertSee('By Kenya’s share, 5.737%, from GEF’s IATI files.');
    projectDetails($apart)->assertSee('Listed apart with its whole grant, not in the totals: GEF’s files don’t give Kenya’s share of this regional project.');
    projectDetails($globalApart)->assertSee('Kenya’s share of this global project.');
    projectDetails($programme)->assertSee('Never: a programme’s projects carry its money.');
});

it('shows Send for approval to those who decide the review queue, and holds it while items wait', function () {
    $lewa = projectOnScreen('18');

    projectsList()
        ->assertActionVisible(TestAction::make('sendForApproval')->table($lewa))
        ->assertActionDisabled(TestAction::make('sendForApproval')->table($lewa))
        ->assertActionHidden(TestAction::make('unpublish')->table($lewa));

    $lewa = confirmOnScreen($this->clerk, '18');

    projectsList()->assertActionEnabled(TestAction::make('sendForApproval')->table($lewa));

    $this->actingAs($this->clerk);

    projectsList()
        ->assertActionEnabled(TestAction::make('sendForApproval')->table($lewa))
        ->assertActionHidden(TestAction::make('unpublish')->table($lewa));

    $agency = projectsStaff(Role::AgencyStaff);
    $agency->assignedProjects()->attach($lewa);
    $this->actingAs($agency);

    projectsList()->assertActionHidden(TestAction::make('sendForApproval')->table($lewa));
});

it('sends a project for approval, shows where it is, and unpublishes it once approved', function () {
    $lewa = confirmOnScreen($this->clerk, '18');
    $this->actingAs($this->clerk);

    projectsList()
        ->callAction(TestAction::make('sendForApproval')->table($lewa), data: ['note' => 'Checked against the agreement.'])
        ->assertHasNoFormErrors()
        ->assertNotified('Sent for approval. GEF 18 goes on the public site once an approver approves it.')
        ->assertSee('Draft, waiting for approval')
        ->assertActionHidden(TestAction::make('sendForApproval')->table($lewa))
        ->assertActionVisible(TestAction::make('openApproval')->table($lewa));

    $item = ApprovalItem::query()->sole();
    $approvals = app(Approvals::class);

    expect($item->latestRevision->note)->toBe('Checked against the agreement.')
        ->and(projectOnScreen('18')->visibility)->toBe(ProjectVisibility::Draft);

    $approvals->take($this->approver, $item);
    $approvals->returnForChanges($this->approver, $item, 'Check the dates.');

    projectsList()->assertSee('Draft, returned for changes');

    $approvals->resubmit($this->clerk, $item);
    $approvals->take($this->approver, $item);
    $approvals->approve($this->approver, $item);
    $this->actingAs($this->approver);
    $lewa = projectOnScreen('18');

    projectsList()
        ->assertActionHidden(TestAction::make('sendForApproval')->table($lewa))
        ->assertActionHidden(TestAction::make('openApproval')->table($lewa))
        ->callAction(TestAction::make('unpublish')->table($lewa), data: ['reason' => 'The OFP asked to wait.'])
        ->assertHasNoFormErrors()
        ->assertNotified('Taken off the public site. GEF 18 is a draft again.');

    expect(projectOnScreen('18')->visibility)->toBe(ProjectVisibility::Draft);
});

it('sends nothing when an item arrived in the review queue while the window was open', function () {
    $lewa = confirmOnScreen($this->clerk, '18');
    $list = projectsList()->mountAction(TestAction::make('sendForApproval')->table($lewa));

    // The nightly sync finds a change while the window is open.
    $this->hosts->files['kenya'] = str_replace('>725000  </value>', '>800000  </value>', $this->hosts->files['kenya']);
    app(GefSync::class)->run(SyncTrigger::Console);

    $list->setActionData(['note' => 'Ready.'])->callMountedAction();

    expect(ApprovalItem::query()->exists())->toBeFalse()
        ->and(projectOnScreen('18')->visibility)->toBe(ProjectVisibility::Draft);

    projectsList()->assertActionDisabled(TestAction::make('sendForApproval')->table($lewa));
});

it('shows a project’s details, its corrections and what waits', function () {
    $lewa = confirmOnScreen($this->clerk, '18');
    $this->hosts->files['kenya'] = str_replace('>725000  </value>', '>800000  </value>', $this->hosts->files['kenya']);
    app(GefSync::class)->run(SyncTrigger::Console);
    app(FieldDecisions::class)->keepOurs($this->clerk, $lewa->openReviewItems()->sole(), 'The signed agreement says 725,000.');
    $naivasha = projectOnScreen('10589');
    $waiting = $naivasha->openReviewItems()->sole();

    expect($waiting->kind)->toBe(SyncChangeKind::NewProject);

    projectDetails($lewa)
        ->assertSee('GEF 18')
        ->assertSee('Lewa Wildlife Conservancy')
        ->assertSee('GEF’s IATI files and project database')
        // What GEF's database adds.
        ->assertSee(['National', 'Medium-size project', 'GEF Trust Fund', 'Kenya', '3,193,000.00'])
        ->assertSee('https://www.thegef.org/projects-operations/projects/18')
        ->assertSee('GEF-2')
        ->assertSee('19 Jul 1999')
        ->assertSee('725,000.00')
        ->assertSee('Corrected')
        ->assertSee('Corrections')
        ->assertSee('USD 725,000.00')
        ->assertSee('USD 800,000.00')
        ->assertSee('The signed agreement says 725,000.')
        ->assertSee('Wanjiru Clerk')
        ->assertSee('Not published')
        ->assertDontSee('Waiting for a decision');

    projectDetails($naivasha)
        ->assertSee('Waiting for a decision')
        ->assertSee("#{$waiting->id} New project")
        ->assertDontSee('the sync asks again only if GEF changes it')
        ->assertDontSee('Corrected')
        ->assertActionDisabled('sendForApproval');
});

it('holds Send for approval when GEF’s change arrived while the details were open', function () {
    $lewa = confirmOnScreen($this->clerk, '18');
    $lewa->forceFill(['visibility' => ProjectVisibility::Published, 'published_at' => now()])->save();
    $details = projectDetails($lewa)->assertDontSee('Waiting for a decision');

    $this->hosts->files['kenya'] = str_replace('>725000  </value>', '>800000  </value>', $this->hosts->files['kenya']);
    app(GefSync::class)->run(SyncTrigger::Console);

    $details->callAction('unpublish', data: ['reason' => 'GEF changed the grant.'])
        ->assertHasNoFormErrors()
        ->assertActionVisible('sendForApproval')
        ->assertActionDisabled('sendForApproval')
        ->assertSee('Waiting for a decision');
});

it('sends for approval from the details page, and links to the public page once approved', function () {
    $lewa = confirmOnScreen($this->clerk, '18');
    $this->actingAs($this->clerk);

    projectDetails($lewa)
        ->assertActionVisible('sendForApproval')
        ->assertActionHidden('unpublish')
        ->callAction('sendForApproval')
        ->assertHasNoFormErrors()
        ->assertNotified('Sent for approval. GEF 18 goes on the public site once an approver approves it.')
        ->assertActionHidden('sendForApproval')
        ->assertActionVisible('openApproval');

    $item = ApprovalItem::query()->sole();
    app(Approvals::class)->take($this->approver, $item);
    app(Approvals::class)->approve($this->approver, $item);
    $this->actingAs($this->approver);

    projectDetails(projectOnScreen('18'))
        ->assertActionHidden('sendForApproval')
        ->assertActionHidden('openApproval')
        ->assertActionVisible('unpublish')
        ->assertSee(route('gef.portal.projects.show', ['gefId' => '18']));
});

it('has no pages to create, edit or delete a project', function () {
    $lewa = projectOnScreen('18');

    $this->get('/admin/projects/create')->assertNotFound();
    $this->get("/admin/projects/{$lewa->id}/edit")->assertNotFound();
    $this->get('/admin/projects/99999999999999999999')->assertNotFound();
    $this->get('/admin/projects/0')->assertNotFound();

    projectsList()->assertTableBulkActionDoesNotExist('delete');
});
