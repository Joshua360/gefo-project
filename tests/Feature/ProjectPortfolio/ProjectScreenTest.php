<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Enums\Role;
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
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

/*
| The Projects screen (step 6c): every project a user reaches, drafts
| included, with what waits in the review queue. OFP approvers and the super
| admin publish and unpublish, with a reason.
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
    app(ProjectDecisions::class)->confirmNewProject($clerk, $item, $project->cycle, 'On the master list.');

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

    expect($projects->pluck('gef_project_id')->all())->toBe(['18', '2123', '3514', '3808', '9071', '9708', '10589', '11153']);

    projectsList()
        ->assertCanSeeTableRecords($projects, inOrder: true)
        ->assertSee('Lewa Wildlife Conservancy')
        ->assertSee('GEF-2')
        ->assertSee('Derived')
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

it('shows Publish only to approvers and the super admin, and holds it while items wait', function () {
    $lewa = projectOnScreen('18');

    projectsList()
        ->assertActionVisible(TestAction::make('publish')->table($lewa))
        ->assertActionDisabled(TestAction::make('publish')->table($lewa))
        ->assertActionHidden(TestAction::make('unpublish')->table($lewa));

    $lewa = confirmOnScreen($this->clerk, '18');

    projectsList()->assertActionEnabled(TestAction::make('publish')->table($lewa));

    $this->actingAs($this->clerk);

    projectsList()
        ->assertActionHidden(TestAction::make('publish')->table($lewa))
        ->assertActionHidden(TestAction::make('unpublish')->table($lewa));
});

it('publishes with a reason, and unpublishes', function () {
    $lewa = confirmOnScreen($this->clerk, '18');

    projectsList()
        ->callAction(TestAction::make('publish')->table($lewa), data: ['reason' => ''])
        ->assertHasFormErrors(['reason' => 'required']);

    expect(projectOnScreen('18')->visibility)->toBe(ProjectVisibility::Draft);

    projectsList()
        ->callAction(TestAction::make('publish')->table($lewa), data: ['reason' => 'Confirmed and checked.'])
        ->assertHasNoFormErrors()
        ->assertNotified('Published. The public site shows GEF 18 now.')
        ->assertSee('Published');

    $lewa = projectOnScreen('18');

    expect($lewa->visibility)->toBe(ProjectVisibility::Published)
        ->and(Activity::query()->where('event', AuditEvent::ProjectPublished->value)->sole()->causer_id)->toBe($this->approver->id);

    projectsList()
        ->assertActionHidden(TestAction::make('publish')->table($lewa))
        ->callAction(TestAction::make('unpublish')->table($lewa), data: ['reason' => 'The OFP asked to wait.'])
        ->assertHasNoFormErrors()
        ->assertNotified('Taken off the public site. GEF 18 is a draft again.');

    expect(projectOnScreen('18')->visibility)->toBe(ProjectVisibility::Draft);
});

it('publishes nothing when an item arrived while the window was open', function () {
    $lewa = confirmOnScreen($this->clerk, '18');
    $list = projectsList()->mountAction(TestAction::make('publish')->table($lewa));

    // The nightly sync finds a change while the window is open.
    $this->hosts->files['kenya'] = str_replace('>725000  </value>', '>800000  </value>', $this->hosts->files['kenya']);
    app(GefSync::class)->run(SyncTrigger::Console);

    $list->setActionData(['reason' => 'Ready.'])->callMountedAction();

    expect(projectOnScreen('18')->visibility)->toBe(ProjectVisibility::Draft)
        ->and(Activity::query()->where('event', AuditEvent::ProjectPublished->value)->exists())->toBeFalse();

    projectsList()->assertActionDisabled(TestAction::make('publish')->table($lewa));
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
        ->assertSee('GEF’s IATI files')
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
        ->assertActionDisabled('publish');
});

it('holds Publish when GEF’s change arrived while the details were open', function () {
    $lewa = confirmOnScreen($this->clerk, '18');
    $lewa->forceFill(['visibility' => ProjectVisibility::Published, 'published_at' => now()])->save();
    $details = projectDetails($lewa)->assertDontSee('Waiting for a decision');

    $this->hosts->files['kenya'] = str_replace('>725000  </value>', '>800000  </value>', $this->hosts->files['kenya']);
    app(GefSync::class)->run(SyncTrigger::Console);

    $details->callAction('unpublish', data: ['reason' => 'GEF changed the grant.'])
        ->assertHasNoFormErrors()
        ->assertActionVisible('publish')
        ->assertActionDisabled('publish')
        ->assertSee('Waiting for a decision');
});

it('publishes from the details page, and links to the public page', function () {
    $lewa = confirmOnScreen($this->clerk, '18');

    projectDetails($lewa)
        ->assertActionVisible('publish')
        ->assertActionHidden('unpublish')
        ->callAction('publish', data: ['reason' => 'Ready.'])
        ->assertHasNoFormErrors()
        ->assertNotified('Published. The public site shows GEF 18 now.')
        ->assertActionHidden('publish')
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
