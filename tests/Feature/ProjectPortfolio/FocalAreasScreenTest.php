<?php

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\Pages\ListApprovals;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\Pages\ViewApproval;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages\ListProjects;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages\ViewProject;
use App\Modules\ProjectPortfolio\FocalAreas\FocalAreasApproval;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublicationApproval;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| The screens for step 10a: "Focal areas" on a project's page, saved at once
| on a draft and sent to Approvals on a published project; the change in
| Approvals; and the focal areas on the Projects list, with a filter for
| projects that have none yet.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    Filament::setCurrentPanel('admin');
    $this->travelTo('2026-12-26 09:00:00');
    $this->clerk = areaScreenStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->approver = areaScreenStaff(Role::OfpApprover, 'Achieng Approver');
    $this->draft = Project::factory()->create([
        'gef_project_id' => '4000',
        'gef_focal_areas' => [],
        'gef_sectors' => ['Forestry development', '<b>Biodiversity</b>'],
    ]);
    $this->published = Project::factory()->published()->create(['gef_project_id' => '9708', 'gef_focal_areas' => ['Biodiversity']]);
    $this->actingAs($this->clerk);
});

function areaScreenStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

function areaPage(Project $project): Testable
{
    return Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()]);
}

it('saves a draft’s focal areas from its page, with GEF’s sectors as a guide', function () {
    areaPage($this->draft)
        ->assertSee('None set yet')
        ->assertSee('Set by staff from GEF’s page for the project.')
        ->mountAction('setFocalAreas')
        ->assertActionDataSet(['focal_areas' => []])
        ->assertMountedActionModalSee('The project is a draft, so they are saved at once.')
        // GEF's files are someone else's data: shown, never run.
        ->assertMountedActionModalSee('GEF’s sectors, as a guide only: Forestry development; <b>Biodiversity</b>.')
        ->assertMountedActionModalDontSeeHtml('<b>Biodiversity</b>')
        ->setActionData(['focal_areas' => []])
        ->callMountedAction()
        ->assertHasFormErrors(['focal_areas' => 'required'])
        ->setActionData(['focal_areas' => ['Land Degradation', 'Biodiversity'], 'note' => 'From GEF’s page.'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Focal areas saved.')
        ->assertSee('Biodiversity, Land Degradation');

    expect($this->draft->fresh()?->gef_focal_areas)->toBe(['Biodiversity', 'Land Degradation'])
        ->and(ApprovalItem::query()->exists())->toBeFalse();
});

it('shows the focal areas GEF’s database lists as the guide, and says where the portal’s came from', function () {
    $this->draft->forceFill(['gef_focal_areas' => ['Biodiversity'], 'gef_database_focal_areas' => ['Biodiversity']])->save();

    areaPage($this->draft)
        ->assertSee('From GEF’s project database.')
        ->mountAction('setFocalAreas')
        ->assertActionDataSet(['focal_areas' => ['Biodiversity']])
        ->assertMountedActionModalSee('GEF’s project database lists Biodiversity.')
        ->assertMountedActionModalDontSee('GEF’s sectors')
        ->setActionData(['focal_areas' => ['Biodiversity', 'Land Degradation'], 'note' => 'GEF’s page lists both.'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertSee('Set by staff. GEF’s project database lists Biodiversity.');
});

it('shows a refusal and keeps the window open', function () {
    $this->draft->forceFill(['gef_focal_areas' => ['Biodiversity']])->save();

    areaPage($this->draft)
        ->callAction('setFocalAreas', data: ['focal_areas' => ['Biodiversity']])
        ->assertNotified('Nothing would change: the project has these focal areas already. Nothing was changed.')
        ->assertActionMounted('setFocalAreas');
});

it('holds Focal areas while the draft waits with an approver to be published, and says why', function () {
    app(Approvals::class)->submit($this->clerk, ProjectPublicationApproval::KEY, $this->draft);

    areaPage($this->draft)
        ->assertActionVisible('setFocalAreas')
        ->assertActionDisabled('setFocalAreas');
});

it('sends a published project’s focal areas to Approvals, and links to them while they wait', function () {
    areaPage($this->published)
        ->assertActionHidden('openFocalAreas')
        ->mountAction('setFocalAreas')
        ->assertActionDataSet(['focal_areas' => ['Biodiversity']])
        ->assertMountedActionModalSee('The project is on the public site, so an OFP approver checks the change in Approvals.')
        ->setActionData(['focal_areas' => ['Biodiversity', 'Climate Change'], 'note' => 'GEF’s page lists both.'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Sent for approval. The public site shows the new focal areas once an approver approves them.')
        ->assertActionHidden('setFocalAreas')
        ->assertActionVisible('openFocalAreas');

    expect(ApprovalItem::query()->sole()->kind)->toBe(FocalAreasApproval::KEY)
        ->and($this->published->fresh()?->gef_focal_areas)->toBe(['Biodiversity']);
});

it('lets the approver compare and approve the change, and the sender change it once returned', function () {
    $item = app(Approvals::class)->submit($this->clerk, FocalAreasApproval::KEY, $this->published, null, [FocalAreasApproval::FIELD => ['Climate Change']]);
    $this->actingAs($this->approver);

    Livewire::test(ListApprovals::class)->assertSee('Focal areas: Climate Change');

    Livewire::test(ViewApproval::class, ['record' => $item->getRouteKey()])
        ->callAction('take')
        ->callAction('returnForChanges', data: ['reason' => 'GEF’s page lists Biodiversity too.'])
        ->assertNotified('Returned for changes.');

    $this->actingAs($this->clerk);

    Livewire::test(ViewApproval::class, ['record' => $item->getRouteKey()])
        ->mountAction('resubmit')
        ->assertActionDataSet(['focal_areas' => ['Climate Change']])
        ->setActionData(['focal_areas' => ['Biodiversity', 'Climate Change']])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Sent again. It waits for an approver.');

    $this->actingAs($this->approver);

    Livewire::test(ViewApproval::class, ['record' => $item->getRouteKey()])
        ->assertSee('Biodiversity, Climate Change')
        ->callAction('take')
        ->mountAction('approve')
        ->assertMountedActionModalSee('GEF 9708 shows Biodiversity, Climate Change as its focal areas on the public site at once.')
        ->callMountedAction()
        ->assertNotified('Approved.');

    expect($item->fresh()?->status)->toBe(ApprovalStatus::Approved)
        ->and($this->published->fresh()?->gef_focal_areas)->toBe(['Biodiversity', 'Climate Change']);
});

it('hides Focal areas from those who see the project but may not correct it', function () {
    $reader = User::factory()->withTwoFactor()->create();
    $reader->givePermissionTo('projects.view_internal');
    $this->draft->assignedUsers()->attach($reader);
    $this->actingAs($reader);

    areaPage($this->draft)
        ->assertSee('GEF 4000')
        ->assertActionHidden('setFocalAreas');
});

it('lists each project’s focal areas and finds those with none set', function () {
    Livewire::test(ListProjects::class)
        ->assertSee('None set')
        ->filterTable('focal_area', 'none')
        ->assertCanSeeTableRecords([$this->draft])
        ->assertCanNotSeeTableRecords([$this->published])
        ->filterTable('focal_area', 'Biodiversity')
        ->assertCanSeeTableRecords([$this->published])
        ->assertCanNotSeeTableRecords([$this->draft]);
});
