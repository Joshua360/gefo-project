<?php

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\ApprovalResource;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\Pages\ListApprovals;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\Pages\ViewApproval;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\Review\FieldDecisions;
use App\Modules\ProjectPortfolio\GefSync\Review\ProjectDecisions;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublicationApproval;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

/*
| The Approvals screen (step 9a, AP1): approvers see what waits, oldest first,
| take an item, and approve, return or reject it on its page. Senders follow
| their items, send them again once fixed, or withdraw them.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    Filament::setCurrentPanel('admin');
    $this->travelTo('2026-10-25 09:00:00');
    $this->hosts = FakeGefHosts::install();
    $this->clerk = inboxStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->approver = inboxStaff(Role::OfpApprover, 'Achieng Approver');
    $this->otherApprover = inboxStaff(Role::OfpApprover, 'Otieno Approver');
    $this->actingAs($this->approver);

    app(GefSync::class)->run(SyncTrigger::Console);
});

function inboxStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

/** A clerk confirms the project and sends it for approval. */
function inboxSent(User $clerk, string $gefProjectId, ?string $note = null): ApprovalItem
{
    $project = Project::query()->where('gef_project_id', $gefProjectId)->sole();
    app(ProjectDecisions::class)->confirmNewProject($clerk, $project->openReviewItems()->sole(), $project->cycle, ['Biodiversity'], 'On the master list.');

    return app(Approvals::class)->submit($clerk, ProjectPublicationApproval::KEY, $project->fresh() ?? $project, $note);
}

function inboxList(): Testable
{
    return Livewire::test(ListApprovals::class);
}

function inboxItem(ApprovalItem $item): Testable
{
    return Livewire::test(ViewApproval::class, ['record' => $item->getRouteKey()]);
}

it('opens for approvers, clerks, agency staff and the super admin, and not for content editors', function (Role $role, int $status) {
    $this->actingAs(inboxStaff($role));

    $this->get('/admin/approvals')->assertStatus($status);
})->with([
    'OFP approver' => [Role::OfpApprover, 200],
    'data clerk' => [Role::DataClerk, 200],
    'super admin' => [Role::SuperAdmin, 200],
    // They correct their own projects (step 9b).
    'agency staff' => [Role::AgencyStaff, 200],
    'content editor' => [Role::ContentEditor, 403],
]);

it('sends people who are signed out to the login', function () {
    auth()->logout();

    $this->get('/admin/approvals')->assertRedirect('/admin/login');
});

it('lists what waits oldest first, with what it is, the project, who sent it and where it is', function () {
    $lewa = inboxSent($this->clerk, '18', 'Ready.');
    $this->travelTo('2026-10-25 10:00:00');
    $naivasha = inboxSent($this->clerk, '10589');
    app(Approvals::class)->take($this->otherApprover, $naivasha);

    inboxList()
        ->assertCanSeeTableRecords([$lewa, $naivasha], inOrder: true)
        ->assertSee('Publish a project')
        ->assertSee('GEF 18 · Lewa Wildlife Conservancy')
        ->assertSee('Wanjiru Clerk')
        ->assertSee('Waiting for an approver')
        ->assertSee('With Otieno Approver')
        ->filterTable('state', 'decided')
        ->assertCanNotSeeTableRecords([$lewa, $naivasha]);

    expect(ApprovalResource::getNavigationBadge())->toBe('1');
});

it('takes an item, returns it with a reason, and approves it once it is sent again', function () {
    $item = inboxSent($this->clerk, '18', 'Checked against the agreement.');

    inboxItem($item)
        ->assertSee('Checked against the agreement.')
        ->assertActionVisible('take')
        ->assertActionHidden('approve')
        ->assertActionHidden('withdraw')
        ->callAction('take')
        ->assertNotified('It is with you now.')
        ->assertActionHidden('take')
        ->assertActionVisible('approve')
        ->assertActionVisible('putBack')
        ->callAction('returnForChanges', data: ['reason' => ''])
        ->assertHasFormErrors(['reason' => 'required'])
        ->setActionData(['reason' => 'Add the co-financing.'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Returned for changes.')
        ->assertActionHidden('approve')
        ->assertActionHidden('returnForChanges');

    $this->actingAs($this->clerk);

    inboxItem($item)
        ->assertSee('Returned for changes by Achieng Approver')
        ->assertSee('Add the co-financing.')
        ->assertActionHidden('take')
        ->assertActionVisible('withdraw')
        ->callAction('resubmit', data: ['note' => 'Co-financing checked.'])
        ->assertNotified('Sent again. It waits for an approver.');

    $this->actingAs($this->approver);

    inboxItem($item)
        ->assertSee('Co-financing checked.')
        ->callAction('take')
        ->callAction('approve', data: ['note' => 'Fine.'])
        ->assertHasNoFormErrors()
        ->assertNotified('Approved.')
        ->assertSee('Approved by Achieng Approver')
        ->assertActionHidden('approve')
        ->assertActionHidden('take');

    expect($item->fresh()?->status)->toBe(ApprovalStatus::Approved)
        ->and(Project::query()->where('gef_project_id', '18')->sole()->visibility)->toBe(ProjectVisibility::Published);
});

it('shows what the public would see, and the history', function () {
    $item = inboxSent($this->clerk, '18', 'Ready.');
    app(Approvals::class)->take($this->approver, $item);

    inboxItem($item)
        ->assertSee('What the public would see')
        ->assertSee('Lewa Wildlife Conservancy')
        ->assertSee('USD 725,000.00')
        ->assertSee('GEF-2')
        ->assertSee('Nothing: it isn’t on the public site')
        ->assertSee('New')
        ->assertSee('History')
        ->assertSee('Sent for approval')
        ->assertSee('Took it to review')
        ->assertSee('Wanjiru Clerk, 25 Oct 2026, 12:00 Nairobi time');
});

it('holds Take for the approver who sent it, and Approve when the project changed after it was sent', function () {
    $project = Project::query()->where('gef_project_id', '18')->sole();
    app(ProjectDecisions::class)->confirmNewProject($this->clerk, $project->openReviewItems()->sole(), $project->cycle, ['Biodiversity'], 'On the master list.');
    $item = app(Approvals::class)->submit($this->approver, ProjectPublicationApproval::KEY, $project);

    inboxItem($item)
        ->assertActionVisible('take')
        ->assertActionDisabled('take');

    $this->actingAs($this->otherApprover);
    app(Approvals::class)->take($this->otherApprover, $item);

    $this->hosts->files['kenya'] = str_replace('>725000  </value>', '>800000  </value>', $this->hosts->files['kenya']);
    app(GefSync::class)->run(SyncTrigger::Console);
    app(FieldDecisions::class)->acceptGef($this->clerk, $project->openReviewItems()->sole(), 'Matches the GEF website.');

    inboxItem($item)
        ->assertSee('It can’t be approved as it was sent')
        ->assertSee('GEF 18 changed after it was sent (GEF grant)')
        ->assertActionDisabled('approve')
        ->assertActionEnabled('returnForChanges');
});

it('changes nothing when someone else took the item while the window was open', function () {
    $item = inboxSent($this->clerk, '18');
    $page = inboxItem($item)->mountAction('take');

    app(Approvals::class)->take($this->otherApprover, $item);

    $page->callMountedAction();

    expect($item->fresh()?->reviewer_id)->toBe($this->otherApprover->id);

    inboxItem($item)
        ->assertSee('In review with Otieno Approver')
        ->assertActionHidden('take')
        ->assertActionHidden('approve');
});

it('lets the sender withdraw an item', function () {
    $item = inboxSent($this->clerk, '18');
    $this->actingAs($this->clerk);

    inboxItem($item)
        ->assertActionHidden('take')
        ->callAction('withdraw', data: ['note' => 'Sent too early.'])
        ->assertNotified('Withdrawn.')
        ->assertActionHidden('withdraw');

    expect($item->fresh()?->status)->toBe(ApprovalStatus::Withdrawn);
});

it('opens no item on a project the user can’t reach, or at an address that isn’t one', function () {
    $item = inboxSent($this->clerk, '18');
    $agency = inboxStaff(Role::AgencyStaff);

    $this->get("/admin/approvals/{$item->id}")->assertOk();
    $this->get('/admin/approvals/abc')->assertNotFound();
    $this->get('/admin/approvals/0')->assertNotFound();
    $this->get('/admin/approvals/99999999999999999999')->assertNotFound();
    $this->get('/admin/approvals/create')->assertNotFound();

    $this->actingAs($agency);

    // As if it didn't exist: not even that it exists is shown.
    $this->get("/admin/approvals/{$item->id}")->assertNotFound();
});
