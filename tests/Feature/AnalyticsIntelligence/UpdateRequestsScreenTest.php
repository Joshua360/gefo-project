<?php

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Filament\Resources\UpdateRequests\Pages\ListUpdateRequests;
use App\Modules\AnalyticsIntelligence\Filament\Resources\UpdateRequests\UpdateRequestResource;
use App\Modules\AnalyticsIntelligence\Filament\UpdateRequestsRelationManager;
use App\Modules\AnalyticsIntelligence\Models\UpdateRequest;
use App\Modules\AnalyticsIntelligence\UpdateRequests\UpdateRequests;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages\ViewProject;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\AgencySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| Requests for an update on staff screens (step 10d): the Update requests
| tab on a project's page, where approvers ask and agency staff answer, and
| the Update requests page, with every request on the projects the reader
| reaches.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    Filament::setCurrentPanel('admin');
    // 09:00 in Nairobi.
    $this->travelTo('2026-12-26 06:00:00');
    $this->undp = Agency::query()->where('code', 'UNDP')->sole();
    $this->approver = requestScreenStaff(Role::OfpApprover, 'Achieng Approver');
    $this->wanjiku = requestScreenStaff(Role::AgencyStaff, 'Wanjiku Agency', $this->undp);
    $this->baraka = requestScreenStaff(Role::AgencyStaff, 'Baraka Agency', $this->undp);
    $this->elsewhere = requestScreenStaff(Role::AgencyStaff, 'Njeri Elsewhere', Agency::query()->where('code', 'UNEP')->sole());
    $this->clerk = requestScreenStaff(Role::DataClerk, 'Wanjiru Clerk');
    // Past mid-term with nothing disbursed: flagged.
    $this->lake = Project::factory()->implementedBy($this->undp)->create([
        'gef_project_id' => '9708',
        'gef_title' => 'Lake Victoria basin',
        'gef_start_date' => '2023-07-01',
        'gef_end_date' => '2027-07-01',
        'gef_grant_usd' => '4000000.00',
    ]);
    $this->mail = mailServerCaptures();

    $this->actingAs($this->approver);
});

function requestScreenStaff(Role $role, string $name, ?Agency $agency = null): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    if ($agency !== null) {
        $user->agencies()->attach($agency);
    }

    return $user;
}

function requestTab(Project $project): Testable
{
    return Livewire::test(UpdateRequestsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class]);
}

it('lets an approver ask the project’s agency staff for an update, with a drafted message due in 14 days', function () {
    $ask = TestAction::make('requestUpdate')->table();

    requestTab($this->lake)
        ->assertSee('No requests yet')
        ->assertActionVisible($ask)
        ->assertActionEnabled($ask)
        ->mountAction($ask)
        ->assertMountedActionModalSee('It goes to Baraka Agency and Wanjiku Agency, the agency staff who reach this project, in their bell and by email.')
        ->assertSchemaStateSet([
            'message' => app(UpdateRequests::class)->suggestedMessage($this->lake),
            'due_on' => '2027-01-09',
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Request sent.')
        ->assertSee('Open')
        ->assertSee('9 Jan 2027');

    expect(UpdateRequest::query()->sole()->only(['requested_by', 'due_on']))->toBe(['requested_by' => $this->approver->id, 'due_on' => '2027-01-09']);
});

it('keeps the button off, saying why, when there is nothing to ask, nobody to ask, or a request is open', function () {
    $ask = TestAction::make('requestUpdate')->table();
    $calm = Project::factory()->implementedBy($this->undp)->create(['gef_start_date' => '2026-01-01', 'gef_end_date' => '2030-01-01']);
    $unstaffed = Project::factory()->create(['gef_start_date' => '2020-01-01', 'gef_end_date' => '2024-01-01']);

    requestTab($calm)->assertActionDisabled($ask)->assertSee('The project has no open risk flags, so there is nothing to ask about.');
    // Said on the tab too, not only when hovering over the button.
    expect(requestTab($calm)->instance()->getTable()->getDescription())->toEndWith('Requests can’t be changed or deleted. The project has no open risk flags, so there is nothing to ask about.');
    requestTab($unstaffed)->assertActionDisabled($ask)->assertSee('Nobody at the project’s agencies has an account yet, so nobody can be asked.');

    app(UpdateRequests::class)->send($this->approver, $this->lake, 'Please update.', '2027-01-09');

    requestTab($this->lake)->assertActionDisabled($ask)->assertSee('A request is open already, due 9 Jan 2027.');
});

it('checks the form, and sends nothing when a request was sent while the window was open', function () {
    requestTab($this->lake)
        ->callAction(TestAction::make('requestUpdate')->table(), data: ['message' => '', 'due_on' => '2027-01-09'])
        ->assertHasFormErrors(['message' => 'required']);
    requestTab($this->lake)
        ->callAction(TestAction::make('requestUpdate')->table(), data: ['message' => 'Please update.', 'due_on' => '2026-12-26'])
        ->assertHasFormErrors(['due_on']);
    requestTab($this->lake)
        ->callAction(TestAction::make('requestUpdate')->table(), data: ['message' => 'Please update.', 'due_on' => '2027-12-27'])
        ->assertHasFormErrors(['due_on']);
    requestTab($this->lake)
        ->callAction(TestAction::make('requestUpdate')->table(), data: ['message' => str_repeat('a', 2001), 'due_on' => '2027-01-09'])
        ->assertHasFormErrors(['message' => 'max']);

    // Someone else asks while the form is open.
    $tab = requestTab($this->lake)->mountAction(TestAction::make('requestUpdate')->table());
    app(UpdateRequests::class)->send($this->approver, $this->lake, 'Please update.', '2027-01-09');

    $tab->callMountedAction()
        ->assertActionDisabled(TestAction::make('requestUpdate')->table())
        ->assertSee('A request is open already, due 9 Jan 2027.');

    expect(UpdateRequest::query()->count())->toBe(1);
});

it('lets the project’s agency staff mark a request done, saying what they updated', function () {
    $request = app(UpdateRequests::class)->send($this->approver, $this->lake, 'Please update.', '2027-01-09');
    $markDone = TestAction::make('markDone')->table($request);

    requestTab($this->lake)->assertActionHidden($markDone)->assertActionVisible(TestAction::make('requestUpdate')->table());

    $this->actingAs($this->wanjiku);

    requestTab($this->lake)
        ->assertActionHidden(TestAction::make('requestUpdate')->table())
        ->assertActionVisible($markDone)
        ->callAction($markDone, data: ['answer' => ''])
        ->assertHasFormErrors(['answer' => 'required']);

    requestTab($this->lake)
        ->callAction($markDone, data: ['answer' => 'Recorded the disbursement to 30 September.'])
        ->assertHasNoFormErrors()
        ->assertNotified('Request marked done. The approver who asked will hear.')
        ->assertSee('Recorded the disbursement to 30 September.')
        ->assertSee('by Wanjiku Agency, 26 Dec 2026, 09:00')
        ->assertActionHidden($markDone);

    expect($request->fresh()?->answered_by)->toBe($this->wanjiku->id);
});

it('shows the tab to those who may ask or answer on the project, and to nobody else', function () {
    $tab = fn (): bool => UpdateRequestsRelationManager::canViewForRecord($this->lake, ViewProject::class);

    expect($tab())->toBeTrue();

    foreach ([[$this->wanjiku, true], [$this->elsewhere, false], [$this->clerk, false], [requestScreenStaff(Role::ContentEditor, 'Editor'), false], [requestScreenStaff(Role::SuperAdmin, 'Admin'), true]] as [$user, $sees]) {
        $this->actingAs($user);
        expect($tab())->toBe($sees);
    }
});

it('lists each reader’s requests on the Update requests page, open ones first, each opening its project', function () {
    $forest = Project::factory()->implementedBy(Agency::query()->where('code', 'UNEP')->sole())->create(['gef_project_id' => '4000', 'gef_title' => 'Mau forest', 'gef_start_date' => '2020-01-01', 'gef_end_date' => '2024-01-01']);
    $tana = Project::factory()->implementedBy($this->undp)->create(['gef_project_id' => '5100', 'gef_title' => 'Tana river', 'gef_start_date' => '2020-01-01', 'gef_end_date' => '2024-01-01']);
    requestScreenStaff(Role::AgencyStaff, 'Juma Unep', Agency::query()->where('code', 'UNEP')->sole());
    $requests = app(UpdateRequests::class);
    $done = $requests->send($this->approver, $tana, 'Add the milestones.', '2026-12-31');
    $requests->markDone($this->baraka, $done, 'Added four milestones.');
    // Sent before the Lake request, but due sooner: listed first.
    $requests->send($this->approver, $forest, 'Record the PIR ratings.', '2027-01-02');
    $requests->send($this->approver, $this->lake, 'Record the disbursement.', '2027-01-09');
    // 2 January has gone by.
    $this->travelTo('2027-01-03 06:00:00');

    Livewire::test(ListUpdateRequests::class)
        ->assertSeeInOrder(['GEF 4000', 'Mau forest', 'Record the PIR ratings.', '2 Jan 2027', 'Overdue', 'GEF 9708', 'Record the disbursement.', '9 Jan 2027', 'Open', 'GEF 5100', 'Add the milestones.', 'Done', 'Added four milestones.'])
        ->assertSeeHtml(e(ProjectResource::getUrl('view', ['record' => $forest])))
        ->filterTable('state', 'overdue')
        ->assertSee('Mau forest')
        ->assertDontSee('Lake Victoria basin');

    expect(UpdateRequestResource::getNavigationBadge())->toBe('2')
        ->and(UpdateRequestResource::getNavigationBadgeColor())->toBe('danger');

    $this->actingAs($this->wanjiku);

    Livewire::test(ListUpdateRequests::class)
        ->assertSee('Lake Victoria basin')
        ->assertSee('Tana river')
        ->assertDontSee('Mau forest');

    expect(UpdateRequestResource::getNavigationBadge())->toBe('1')
        ->and(UpdateRequestResource::getNavigationBadgeColor())->toBe('warning');

    // 9 January, the day the Lake request is due: not overdue yet.
    $this->travelTo('2027-01-09 06:00:00');

    expect(UpdateRequestResource::getNavigationBadgeColor())->toBe('warning');
});

it('shows what staff typed as text, never as HTML', function () {
    $request = app(UpdateRequests::class)->send($this->approver, $this->lake, '<script>alert(1)</script>', '2027-01-09');
    app(UpdateRequests::class)->markDone($this->wanjiku, $request, '<b>Done</b>');

    requestTab($this->lake)
        ->assertSee('<script>alert(1)</script>')
        ->assertDontSeeHtml('<script>alert(1)</script>')
        ->assertSee('<b>Done</b>')
        ->assertDontSeeHtml('<b>Done</b>');
});

it('opens the Update requests page to approvers and agency staff only', function () {
    $this->get('/admin/update-requests')->assertOk()->assertSee('Update requests');

    $this->actingAs($this->wanjiku);
    $this->get('/admin/update-requests')->assertOk();
    $this->get(ProjectResource::getUrl('view', ['record' => $this->lake]))->assertOk()->assertSee('Update requests');

    foreach ([$this->clerk, requestScreenStaff(Role::ContentEditor, 'Editor')] as $user) {
        $this->actingAs($user);
        $this->get('/admin/update-requests')->assertForbidden();
    }
});

it('gives a data clerk no way into requests for an update: no link, no tab', function () {
    // Its own test: Filament builds the menu once for each app instance.
    $this->actingAs($this->clerk);

    $this->get(ProjectResource::getUrl('view', ['record' => $this->lake]))->assertOk()->assertDontSee('Update requests');
});
