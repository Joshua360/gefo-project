<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Filament\Resources\ReviewItems\Pages\ListReviewItems;
use App\Modules\ProjectPortfolio\Filament\Resources\ReviewItems\ReviewItemResource;
use App\Modules\ProjectPortfolio\GefSync\Enums\ReviewResolution;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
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
| The review queue screen (step 6b, DC2): clerks, approvers and the super
| admin see what the sync found, oldest first, and decide each item with a
| reason. Decided items stay, behind a filter.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    Filament::setCurrentPanel('admin');
    // 09:00 UTC is 12:00 in Nairobi.
    $this->travelTo('2026-10-25 09:00:00');
    $this->hosts = FakeGefHosts::install();
    $this->clerk = queueStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->actingAs($this->clerk);

    queueSync();
    $this->lewaNew = queueItem('18', SyncChangeKind::NewProject);
});

function queueStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

function queueSync(): SyncRun
{
    return app(GefSync::class)->run(SyncTrigger::Console);
}

function reviewQueue(): Testable
{
    return Livewire::test(ListReviewItems::class);
}

function queueItem(string $gefProjectId, SyncChangeKind $kind, ?string $field = null): SyncChange
{
    return SyncChange::query()
        ->whereRelation('project', 'gef_project_id', $gefProjectId)
        ->where('kind', $kind->value)
        ->where('field', $field)
        ->latest('id')
        ->firstOrFail();
}

/** GEF changes Lewa's grant, and the next run holds it for review. */
function queueGrantChange(FakeGefHosts $hosts): SyncChange
{
    $hosts->files['kenya'] = str_replace('>725000  </value>', '>800000  </value>', $hosts->files['kenya']);
    queueSync();

    return queueItem('18', SyncChangeKind::FieldChanged, 'gef_grant_usd');
}

it('opens for clerks, OFP approvers and the super admin, and nobody else', function (Role $role, int $status) {
    $this->actingAs(queueStaff($role))->get('/admin/gef-review')->assertStatus($status);
})->with([
    'data clerk' => [Role::DataClerk, 200],
    'OFP approver' => [Role::OfpApprover, 200],
    'super admin' => [Role::SuperAdmin, 200],
    'agency staff' => [Role::AgencyStaff, 403],
    'content editor' => [Role::ContentEditor, 403],
]);

it('lists what waits, oldest first, and counts it beside the menu entry', function () {
    $grant = queueGrantChange($this->hosts);
    $waiting = SyncChange::query()->open()->orderBy('id')->get();

    // A draft for each of Kenya's 13 projects, and the grant change.
    expect($waiting)->toHaveCount(14)
        ->and(ReviewItemResource::getNavigationBadge())->toBe('14');

    reviewQueue()
        ->set('tableRecordsPerPage', 25)
        ->assertCanSeeTableRecords($waiting, inOrder: true)
        ->assertSee('Review queue')
        ->assertSee('GEF 18 · Lewa Wildlife Conservancy')
        ->assertSee('New project')
        ->assertSee('GEF changed a field')
        ->assertSee('GEF grant')
        ->assertSee('USD 800,000.00')
        ->assertSee('USD 725,000.00')
        ->assertSee('Waiting');

    expect($grant->isOpen())->toBeTrue();
});

it('never lists what the sync applied by itself', function () {
    $this->hosts->files['kenya'] = str_replace("<title>\n       <narrative>Lewa Wildlife Conservancy</narrative>", "<title>\n       <narrative>Lewa Wildlife Conservancy Trust</narrative>", $this->hosts->files['kenya']);
    queueSync();
    $applied = queueItem('18', SyncChangeKind::FieldChanged, 'gef_title');

    expect($applied->status->value)->toBe('applied');

    reviewQueue()
        ->filterTable('state', null)
        ->assertCanSeeTableRecords([$this->lewaNew])
        ->assertCanNotSeeTableRecords([$applied]);
});

it('shows a user only the items on projects they reach', function () {
    $officer = queueStaff(Role::AgencyStaff);
    $officer->givePermissionTo('sync.resolve');
    Project::query()->where('gef_project_id', '9708')->sole()->assignedUsers()->attach($officer);
    $this->actingAs($officer);

    reviewQueue()
        ->assertCanSeeTableRecords([queueItem('9708', SyncChangeKind::NewProject)])
        ->assertCanNotSeeTableRecords([$this->lewaNew]);

    expect(ReviewItemResource::getNavigationBadge())->toBe('1');
});

it('moves a decided item behind the "Decided" filter, with who decided and why', function () {
    reviewQueue()
        ->callAction(TestAction::make('confirmProject')->table($this->lewaNew), data: ['focal_areas' => ['Biodiversity'], 'reason' => 'On the master list.'])
        ->assertHasNoFormErrors()
        ->assertNotified('Project confirmed. It waits for an approver to publish it.')
        ->assertCanNotSeeTableRecords([$this->lewaNew])
        ->filterTable('state', 'decided')
        ->assertCanSeeTableRecords([$this->lewaNew])
        ->assertSee('Confirmed')
        ->assertSee('Wanjiru Clerk');

    expect(ReviewItemResource::getNavigationBadge())->toBe('12');
});

it('shows what GEF said, says now, and what the portal shows, with the correction’s reason', function () {
    $project = Project::query()->where('gef_project_id', '18')->sole();
    $project->overrides()->create(['field' => 'gef_grant_usd', 'value' => '725000.00', 'gef_value' => '725000.00', 'reason' => 'Per the signed agreement.', 'user_id' => $this->clerk->id]);
    $grant = queueGrantChange($this->hosts);

    reviewQueue()
        ->mountAction(TestAction::make('view')->table($grant))
        ->assertMountedActionModalSee([
            'Conflict',
            'GEF now says',
            'USD 800,000.00',
            'GEF said before',
            'USD 725,000.00',
            '“Per the signed agreement.”',
            'Staff corrected this field, and GEF has changed it since.',
            'https://www.thegef.org/projects-operations/projects/18',
        ]);
});

it('shows a new project as GEF sent it, with where its cycle came from', function () {
    reviewQueue()
        ->mountAction(TestAction::make('view')->table($this->lewaNew))
        ->assertMountedActionModalSee([
            'The project as GEF sent it',
            'GEF-2 (from GEF’s project database)',
            '19 Jul 1999',
            'WB',
        ]);
});

it('accepts GEF’s value only with a reason', function () {
    $grant = queueGrantChange($this->hosts);

    reviewQueue()
        ->callAction(TestAction::make('acceptGef')->table($grant), data: ['reason' => ''])
        ->assertHasFormErrors(['reason' => 'required']);

    expect($grant->fresh()?->isOpen())->toBeTrue();

    reviewQueue()
        ->callAction(TestAction::make('acceptGef')->table($grant), data: ['reason' => 'Amended agreement.'])
        ->assertHasNoFormErrors()
        ->assertNotified('GEF’s value accepted.');

    expect($grant->fresh()?->resolution)->toBe(ReviewResolution::AcceptedGef)
        ->and(Project::query()->where('gef_project_id', '18')->value('gef_grant_usd'))->toBe('800000.00');
});

it('keeps the portal’s value', function () {
    $grant = queueGrantChange($this->hosts);

    reviewQueue()
        ->callAction(TestAction::make('keepOurs')->table($grant), data: ['reason' => 'GEF’s figure is a typo.'])
        ->assertHasNoFormErrors()
        ->assertNotified('The portal’s value kept.');

    expect($grant->fresh()?->resolution)->toBe(ReviewResolution::KeptOurs)
        ->and(Project::query()->where('gef_project_id', '18')->value('gef_grant_usd'))->toBe('725000.00');
});

it('offers each item only the decisions that fit it', function () {
    $grant = queueGrantChange($this->hosts);
    $manual = Project::factory()->create(['gef_project_id' => '99999', 'source' => 'manual']);
    $identifier = new SyncChange;
    $identifier->forceFill([
        'sync_run_id' => SyncRun::query()->value('id'), 'project_id' => $manual->id, 'kind' => SyncChangeKind::FieldChanged,
        'field' => 'iati_identifier', 'new_value' => 'XI-BRIDGE-6385676864-99999', 'status' => 'pending',
    ])->save();

    reviewQueue()
        ->assertActionVisible(TestAction::make('confirmProject')->table($this->lewaNew))
        ->assertActionHidden(TestAction::make('acceptGef')->table($this->lewaNew))
        ->assertActionHidden(TestAction::make('linkAgency')->table($this->lewaNew))
        ->assertActionVisible(TestAction::make('acceptGef')->table($grant))
        ->assertActionVisible(TestAction::make('keepOurs')->table($grant))
        ->assertActionHidden(TestAction::make('acknowledge')->table($grant))
        ->assertActionVisible(TestAction::make('acceptGef')->table($identifier))
        // Only GEF sets the identifier.
        ->assertActionHidden(TestAction::make('keepOurs')->table($identifier))
        ->filterTable('kind', SyncChangeKind::FieldChanged->value)
        ->assertSee('Merge with GEF')
        ->assertSee('Entered by hand');
});

it('confirms a new project with the cycle the clerk chose', function () {
    $gef3 = Cycle::query()->where('code', 'GEF-3')->sole();

    reviewQueue()
        ->mountAction(TestAction::make('confirmProject')->table($this->lewaNew))
        ->assertSchemaStateSet(['cycle' => Project::query()->where('gef_project_id', '18')->value('cycle_id')])
        ->assertMountedActionModalSee('GEF’s project database gives GEF-2.')
        ->setActionData(['cycle' => $gef3->id, 'focal_areas' => ['Land Degradation', 'Biodiversity'], 'reason' => 'GEF website says GEF-3.'])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $lewa = Project::query()->with('cycle')->where('gef_project_id', '18')->sole();

    expect($lewa->cycle?->code)->toBe('GEF-3')
        ->and($lewa->cycle_is_derived)->toBeFalse()
        // In the order the portal lists them.
        ->and($lewa->gef_focal_areas)->toBe(['Biodiversity', 'Land Degradation']);
});

it('fills in the focal areas GEF’s database lists when confirming', function () {
    reviewQueue()
        ->mountAction(TestAction::make('confirmProject')->table($this->lewaNew))
        ->assertSchemaStateSet(['focal_areas' => ['Biodiversity']])
        ->assertMountedActionModalSee('GEF’s project database lists Biodiversity.');
});

it('asks for focal areas when confirming, with GEF’s sectors as a guide, where GEF’s database gives none', function () {
    $lewa = Project::query()->where('gef_project_id', '18')->sole();
    // As the sync leaves a project GEF's database gives no focal areas for.
    $lewa->forceFill(['gef_focal_areas' => [], 'gef_database_focal_areas' => null])->save();
    expect($lewa->gef_sectors)->not->toBe([]);

    reviewQueue()
        ->mountAction(TestAction::make('confirmProject')->table($this->lewaNew))
        ->assertSchemaStateSet(['focal_areas' => []])
        ->assertMountedActionModalSee('GEF’s sectors, as a guide only: '.implode('; ', $lewa->gef_sectors).'.')
        ->setActionData(['focal_areas' => [], 'reason' => 'On the master list.'])
        ->callMountedAction()
        ->assertHasFormErrors(['focal_areas' => 'required']);

    expect($this->lewaNew->fresh()?->isOpen())->toBeTrue()
        ->and($lewa->fresh()?->gef_focal_areas)->toBe([]);
});

it('offers only GEF’s focal areas when confirming', function () {
    reviewQueue()
        ->callAction(TestAction::make('confirmProject')->table($this->lewaNew), data: ['focal_areas' => ['Biodiversity', 'Oceans'], 'reason' => 'On the master list.'])
        ->assertHasFormErrors(['focal_areas.1' => 'in']);

    expect($this->lewaNew->fresh()?->isOpen())->toBeTrue()
        ->and(Project::query()->where('gef_project_id', '18')->sole()->gef_focal_areas)->toBe(['Biodiversity']);
});

it('links or adds the agency GEF names', function () {
    foreach (['kenya', 'regional'] as $feed) {
        $this->hosts->files[$feed] = str_replace(['ref="44000"', '<narrative>World Bank </narrative>'], ['ref="XM-EXAMPLE-1"', '<narrative>Example Agency</narrative>'], $this->hosts->files[$feed]);
    }

    queueSync();
    [$first, $second] = SyncChange::query()->open()->where('kind', SyncChangeKind::UnknownAgency->value)->orderBy('id')->get()->all();

    reviewQueue()
        ->filterTable('kind', SyncChangeKind::UnknownAgency->value)
        ->assertSee('Example Agency (IATI reference XM-EXAMPLE-1)')
        ->mountAction(TestAction::make('addAgency')->table($first))
        ->assertSchemaStateSet(['name' => 'Example Agency'])
        ->setActionData(['code' => 'EXA', 'reason' => 'A new GEF agency.'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Agency added.');

    expect(Agency::query()->where('code', 'EXA')->value('iati_org_ref'))->toBe('XM-EXAMPLE-1')
        // The same agency on the other project was answered too.
        ->and($second->fresh()?->resolution)->toBe(ReviewResolution::AgencyAdded);
});

it('shows a refusal and changes nothing', function () {
    foreach (['kenya', 'regional'] as $feed) {
        $this->hosts->files[$feed] = str_replace(['ref="44000"', '<narrative>World Bank </narrative>'], ['ref="XM-EXAMPLE-1"', '<narrative>Example Agency</narrative>'], $this->hosts->files[$feed]);
    }

    queueSync();
    $item = SyncChange::query()->open()->where('kind', SyncChangeKind::UnknownAgency->value)->orderBy('id')->firstOrFail();

    reviewQueue()
        ->callAction(TestAction::make('addAgency')->table($item), data: ['code' => 'WB', 'name' => 'Example Agency', 'reason' => 'New.'])
        ->assertNotified('The portal already has an agency with the code WB. Link to it, or choose another code. Nothing was changed.')
        ->assertActionMounted(TestAction::make('addAgency')->table($item));

    expect($item->fresh()?->isOpen())->toBeTrue();

    // The first sync recorded the World Bank's own reference, so it can't take a second one.
    reviewQueue()
        ->callAction(TestAction::make('linkAgency')->table($item), data: ['agency' => Agency::query()->where('code', 'WB')->value('id'), 'reason' => 'Renamed.'])
        ->assertNotified('WB already has the IATI reference 44000, so it can’t take GEF’s XM-EXAMPLE-1 as well. Nothing was changed.');

    reviewQueue()
        ->callAction(TestAction::make('linkAgency')->table($item), data: ['agency' => Agency::query()->where('code', 'UNIDO')->value('id'), 'reason' => 'UNIDO’s reference.'])
        ->assertHasNoFormErrors()
        ->assertNotified('Linked to UNIDO.');

    expect($item->fresh()?->resolution)->toBe(ReviewResolution::AgencyLinked);
});

it('acknowledges a project that left GEF’s feed', function () {
    $this->hosts->files['kenya'] = (string) preg_replace('#<iati-activity[^>]*>\s*<iati-identifier>XI-BRIDGE-6385676864-9708</iati-identifier>.*?</iati-activity>#s', '', $this->hosts->files['kenya'], 1);
    $this->hosts->export = (string) preg_replace('/^".*?",9708,.*\R/m', '', $this->hosts->export, 1);
    queueSync();
    $left = queueItem('9708', SyncChangeKind::LeftFeed);

    reviewQueue()
        ->assertSee('Left GEF’s feed')
        ->assertSee('No longer in GEF’s feed')
        ->callAction(TestAction::make('acknowledge')->table($left), data: ['reason' => 'GEF dropped it.'])
        ->assertHasNoFormErrors()
        ->assertNotified('Acknowledged.');

    expect($left->fresh()?->resolution)->toBe(ReviewResolution::Acknowledged);
});

it('never lets anyone change or delete an item by hand', function () {
    expect($this->clerk->can('update', $this->lewaNew))->toBeFalse()
        ->and($this->clerk->can('delete', $this->lewaNew))->toBeFalse()
        ->and($this->clerk->can('create', SyncChange::class))->toBeFalse()
        ->and($this->clerk->can('decide', $this->lewaNew))->toBeTrue()
        ->and(queueStaff(Role::AgencyStaff)->can('decide', $this->lewaNew))->toBeFalse();
});
