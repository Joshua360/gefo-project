<?php

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\Pages\ListApprovals;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\Pages\ViewApproval;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages\ListProjects;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages\ViewProject;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\Review\ProjectDecisions;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectCatalog;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublishing;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

/*
| The screens for DC3 and DC4 (step 9b): "Propose correction" on a project's
| page, the correction in Approvals, sent again with changes once returned,
| and "New project (not in GEF feed)" on the Projects list.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    Filament::setCurrentPanel('admin');
    $this->travelTo('2026-10-25 09:00:00');
    $this->hosts = FakeGefHosts::install();
    $this->clerk = fixScreenStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->approver = fixScreenStaff(Role::OfpApprover, 'Achieng Approver');

    app(GefSync::class)->run(SyncTrigger::Console);
    $lewa = fixScreenProject('18');
    app(ProjectDecisions::class)->confirmNewProject($this->clerk, $lewa->openReviewItems()->sole(), $lewa->cycle, ['Biodiversity'], 'On the master list.');
    app(ProjectPublishing::class)->publish($this->approver, fixScreenProject('18'), 'Checked.');
    $this->actingAs($this->clerk);
});

function fixScreenStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

function fixScreenProject(string $gefProjectId): Project
{
    return Project::query()->where('gef_project_id', $gefProjectId)->sole();
}

function fixScreenDetails(Project $project): Testable
{
    return Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()]);
}

function fixScreenItem(ApprovalItem $item): Testable
{
    return Livewire::test(ViewApproval::class, ['record' => $item->getRouteKey()]);
}

it('proposes a correction from the project’s page, filled with what the project shows', function () {
    fixScreenDetails(fixScreenProject('18'))
        ->assertActionVisible('proposeCorrection')
        ->assertActionHidden('openCorrection')
        ->mountAction('proposeCorrection')
        ->assertActionDataSet([
            'gef_title' => 'Lewa Wildlife Conservancy',
            'gef_grant_usd' => '725000.00',
            'implementing_agencies' => ['WB'],
            'gef_end_date' => '2003-10-01',
        ])
        ->setActionData(['gef_grant_usd' => '800000', 'reason' => ''])
        ->callMountedAction()
        ->assertHasFormErrors(['reason' => 'required'])
        ->setActionData(['reason' => 'The grant agreement says 800,000.'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Correction sent. The project changes once an approver approves it.')
        ->assertActionHidden('proposeCorrection')
        ->assertActionVisible('openCorrection');

    $item = ApprovalItem::query()->sole();

    expect($item->kind)->toBe('project_correction')
        ->and(array_keys($item->latestRevision->snapshot['changes']))->toBe(['gef_grant_usd'])
        ->and(fixScreenProject('18')->gef_grant_usd)->toBe('725000.00');
});

it('shows a refused correction and keeps the window open', function () {
    fixScreenDetails(fixScreenProject('18'))
        ->callAction('proposeCorrection', data: ['gef_grant_usd' => 'lots', 'reason' => 'Wrong.'])
        ->assertNotified('Give the GEF grant in US dollars, such as 1250000 or 1250000.50. Nothing was changed.')
        ->assertActionMounted('proposeCorrection');

    expect(ApprovalItem::query()->exists())->toBeFalse();
});

it('holds Propose correction while items wait in the review queue, and hides it from those who may not', function () {
    $this->hosts->files['kenya'] = str_replace('>725000  </value>', '>800000  </value>', $this->hosts->files['kenya']);
    app(GefSync::class)->run(SyncTrigger::Console);

    fixScreenDetails(fixScreenProject('18'))->assertActionDisabled('proposeCorrection');

    // Content editors don't reach projects at all: the page doesn't exist for them.
    $this->actingAs(fixScreenStaff(Role::ContentEditor));
    $this->get(ProjectResource::getUrl('view', ['record' => fixScreenProject('18')]))->assertNotFound();
});

it('lets the approver compare and approve it, and the sender change it once returned', function () {
    $item = app(Approvals::class)->submit($this->clerk, 'project_correction', fixScreenProject('18'), 'The grant agreement says so.', ['gef_grant_usd' => '800000', 'gef_title' => 'Lewa Trust']);
    $this->actingAs($this->approver);

    Livewire::test(ListApprovals::class)->assertSee('Correct Title, GEF grant');

    fixScreenItem($item)
        ->assertSee('Their reason')
        ->assertSee('The grant agreement says so.')
        ->assertSee('USD 800,000.00')
        ->assertSee('USD 725,000.00')
        ->callAction('take')
        ->callAction('returnForChanges', data: ['reason' => 'Keep GEF’s title.'])
        ->assertNotified('Returned for changes.');

    $this->actingAs($this->clerk);
    fixScreenDetails(fixScreenProject('18'))->assertActionVisible('openCorrection');

    fixScreenItem($item)
        ->mountAction('resubmit')
        ->assertActionDataSet(['gef_title' => 'Lewa Trust', 'gef_grant_usd' => '800000.00'])
        ->setActionData(['gef_title' => 'Lewa Wildlife Conservancy', 'note' => 'Title left as GEF has it.'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Sent again. It waits for an approver.');

    $this->actingAs($this->approver);

    fixScreenItem($item)
        ->callAction('take')
        ->mountAction('approve')
        ->assertMountedActionModalSee('GEF 18 shows the new values on the public site at once')
        ->callMountedAction()
        ->assertNotified('Approved.');

    expect($item->fresh()?->status)->toBe(ApprovalStatus::Approved)
        ->and(fixScreenProject('18')->gef_title)->toBe('Lewa Wildlife Conservancy')
        ->and(fixScreenProject('18')->gef_grant_usd)->toBe('800000.00');

    // The tests' public pages show Joshua's sample data, so read what they would get.
    expect(app(EloquentPublicProjectCatalog::class)->findPublishedByGefId('18'))
        ->gefGrantUsd->toBe('800000.00')
        ->correctedFields->toBe(['gefGrantUsd']);
});

it('adds a project by hand from the Projects list, for those who may', function () {
    Livewire::test(ListProjects::class)
        ->assertActionVisible('addByHand')
        ->callAction('addByHand', data: [
            'gef_project_id' => '99001',
            'cycle' => 'GEF-8',
            'focal_areas' => ['Land Degradation', 'Climate Change'],
            'gef_title' => 'Mau Forest Restoration',
            'implementing_agencies' => ['UNEP'],
            'gef_stage' => 'project_approved',
            'gef_grant_usd' => '1250000',
            'gef_start_date' => '2025-01-01',
            'gef_end_date' => '2029-12-31',
            'note' => 'From the CEO endorsement letter.',
        ])
        ->assertHasNoFormErrors()
        ->assertNotified('GEF 99001 saved as a draft and sent for approval.')
        ->assertRedirect(ProjectResource::getUrl('view', ['record' => fixScreenProject('99001')]));

    $mau = fixScreenProject('99001');

    expect($mau->source)->toBe(ProjectSource::Manual)
        ->and($mau->gef_focal_areas)->toBe(['Climate Change', 'Land Degradation'])
        ->and($mau->visibility)->toBe(ProjectVisibility::Draft)
        ->and($mau->publicationApproval?->submitted_by)->toBe($this->clerk->id);

    Livewire::test(ListProjects::class)
        ->callAction('addByHand', data: ['gef_project_id' => '99001', 'cycle' => 'GEF-8', 'focal_areas' => ['Biodiversity'], 'gef_title' => 'Again', 'implementing_agencies' => ['UNEP'], 'gef_stage' => 'project_approved'])
        ->assertNotified('GEF 99001 is in the portal already. Nothing was changed.');

    $agency = fixScreenStaff(Role::AgencyStaff);
    $this->actingAs($agency);

    Livewire::test(ListProjects::class)->assertActionHidden('addByHand');
});
