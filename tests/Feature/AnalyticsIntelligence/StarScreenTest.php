<?php

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Filament\Widgets\StarTable;
use App\Modules\AnalyticsIntelligence\Filament\Widgets\StarUseNotEnteredTable;
use App\Modules\AnalyticsIntelligence\Models\StarAllocation;
use App\Modules\AnalyticsIntelligence\Models\StarUse;
use App\Modules\AnalyticsIntelligence\Star\StarAllocations;
use App\Modules\AnalyticsIntelligence\Star\StarUses;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages\ViewProject;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

/*
| STAR on staff screens (step 10e): the dashboard's STAR table, where the
| OFP sets each cycle's allocation; the list of projects whose STAR use
| isn't entered; and STAR use on a project's page. OFP approvers and the
| super admin see them; nobody else does.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    Filament::setCurrentPanel('admin');
    $this->travelTo('2026-12-26 06:00:00');
    $this->approver = starScreenStaff(Role::OfpApprover, 'Achieng Approver');
    $this->gef8 = Cycle::query()->where('code', 'GEF-8')->sole();
    $this->lake = starScreenProject('9708', 'Lake Victoria basin', $this->gef8, ['Biodiversity'], '4000000.00', '100');
    $this->tana = starScreenProject('5100', 'Tana river', $this->gef8, ['Biodiversity', 'Land Degradation'], '3000000.00', '100');
    $this->old = starScreenProject('3000', 'Mau forest', Cycle::query()->where('code', 'GEF-4')->sole(), ['Biodiversity'], '1000000.00', '100');

    $this->actingAs($this->approver);
});

function starScreenStaff(Role $role, string $name): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

/** @param  list<string>  $focalAreas */
function starScreenProject(string $gefId, string $title, Cycle $cycle, array $focalAreas, string $grant, string $kenyaShare): Project
{
    return Project::factory()->create([
        'gef_project_id' => $gefId,
        'gef_title' => $title,
        'cycle_id' => $cycle->id,
        'gef_focal_areas' => $focalAreas,
        'gef_grant_usd' => $grant,
        'gef_kenya_share_percent' => $kenyaShare,
    ]);
}

it('shows each STAR cycle’s allocation, what is programmed and what is left, with the projects still to enter', function () {
    app(StarAllocations::class)->set($this->approver, $this->gef8, ['biodiversity' => '8000000', 'climate_change' => '1000000', 'land_degradation' => ''], null);
    app(StarUses::class)->set($this->approver, $this->lake, ['biodiversity' => '4000000', 'climate_change' => '1500000', 'land_degradation' => '0'], null);

    Livewire::test(StarTable::class)
        ->assertSee('Kenya’s STAR allocation for each GEF cycle from GEF-5')
        ->assertSeeInOrder(['GEF-5', 'GEF-6', 'GEF-7', 'GEF-8', 'GEF-9'])
        ->assertSeeInOrder([
            'GEF-8', '1 Jul 2022 to 30 Jun 2026',
            'USD 4,000,000.00 left', 'Allocated USD 8,000,000.00 · programmed USD 4,000,000.00',
            'USD 500,000.00 over', 'Allocated USD 1,000,000.00 · programmed USD 1,500,000.00',
            'Not entered', 'programmed USD 0.00',
            'Not entered', 'programmed USD 5,500,000.00',
            '1 of 2 projects',
            'GEF-9',
        ])
        ->assertDontSee('GEF-4');
});

it('lets an approver set a cycle’s allocation, starting from what is there', function () {
    $set = TestAction::make('setAllocation')->table($this->gef8);

    Livewire::test(StarTable::class)
        ->assertActionVisible($set)
        ->callAction($set, data: ['biodiversity' => '8,000,000', 'climate_change' => '', 'land_degradation' => '2000000.50', 'note' => 'GEF letter of 1 July 2022.'])
        ->assertHasNoFormErrors()
        ->assertNotified('STAR allocation for GEF-8 saved.')
        ->assertSee('USD 8,000,000.00 left')
        ->mountAction($set)
        ->assertSchemaStateSet(['biodiversity' => '8000000.00', 'climate_change' => null, 'land_degradation' => '2000000.50', 'note' => 'GEF letter of 1 July 2022.']);

    expect(StarAllocation::query()->sole()->updated_by)->toBe($this->approver->id);
});

it('checks the allocation form', function () {
    Livewire::test(StarTable::class)
        ->callAction(TestAction::make('setAllocation')->table($this->gef8), data: ['biodiversity' => 'a lot', 'climate_change' => '-5', 'land_degradation' => ''])
        ->assertHasFormErrors(['biodiversity' => 'regex', 'climate_change' => 'regex']);

    expect(StarAllocation::query()->count())->toBe(0);
});

it('lists the projects in STAR’s cycles without STAR use, and enters it from the list, starting from the grant', function () {
    $enter = TestAction::make('setStarUse')->table($this->lake);

    Livewire::test(StarUseNotEnteredTable::class)
        ->assertSeeInOrder(['GEF 5100', 'Tana river', 'GEF-8', 'Biodiversity, Land Degradation', 'USD 3,000,000.00', 'GEF 9708', 'Lake Victoria basin'])
        ->assertDontSee('Mau forest')
        ->assertSeeHtml(e(ProjectResource::getUrl('view', ['record' => $this->lake])))
        ->mountAction($enter)
        ->assertMountedActionModalSee('As a national project in one focal area, its GEF grant is filled in to start with')
        ->assertSchemaStateSet(['biodiversity' => '4000000.00', 'climate_change' => '0.00', 'land_degradation' => '0.00'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('STAR use saved.')
        ->assertDontSee('Lake Victoria basin')
        ->assertSee('Tana river');

    expect(StarUse::query()->sole()->only(['project_id', 'biodiversity_usd']))->toBe(['project_id' => $this->lake->id, 'biodiversity_usd' => '4000000.00']);

    Livewire::test(StarUseNotEnteredTable::class)
        ->mountAction(TestAction::make('setStarUse')->table($this->tana))
        ->assertSchemaStateSet(['biodiversity' => null, 'climate_change' => null, 'land_degradation' => null])
        ->callMountedAction()
        ->assertHasFormErrors(['biodiversity' => 'required', 'climate_change' => 'required', 'land_degradation' => 'required']);
});

it('lists only the projects the reader reaches', function () {
    $assigned = starScreenStaff(Role::OfpApprover, 'Otieno Approver');
    Spatie\Permission\Models\Role::findByName(Role::OfpApprover->value)->revokePermissionTo(Permission::ProjectsAccessAll->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $assigned->assignedProjects()->attach($this->lake);
    $this->actingAs($assigned);

    Livewire::test(StarUseNotEnteredTable::class)
        ->assertSee('Lake Victoria basin')
        ->assertDontSee('Tana river');
    Livewire::test(StarTable::class)
        ->assertSee('1 of 1 project')
        ->assertDontSee('1 of 1 projects');
});

it('shows a project’s STAR use on its page, with a button to enter or change it', function () {
    $page = fn (Project $project) => Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()]);

    $page($this->lake)
        ->assertSee('STAR use')
        ->assertSee('Not entered yet, so the project counts as programming nothing.')
        ->assertActionVisible('setStarUse')
        ->callAction('setStarUse', data: ['biodiversity' => '4100000', 'climate_change' => '0', 'land_degradation' => '0', 'note' => '<b>CEO endorsement</b>'])
        ->assertNotified('STAR use saved.');

    $page($this->lake->fresh())
        ->assertSee('Biodiversity USD 4,100,000.00 · Climate Change USD 0.00 · Land Degradation USD 0.00')
        ->assertSee('Source: <b>CEO endorsement</b>')
        ->assertDontSeeHtml('<b>CEO endorsement</b>');

    $page($this->old)
        ->assertActionHidden('setStarUse')
        ->assertSee('STAR began with GEF-5, and the project is in GEF-4, so it has no STAR use.');
});

it('shows STAR to approvers and the super admin, and to nobody else', function (Role $role, bool $sees) {
    $this->actingAs(starScreenStaff($role, 'Someone'));

    expect(StarTable::canView())->toBe($sees)
        ->and(StarUseNotEnteredTable::canView())->toBe($sees);

    if (! $sees) {
        Livewire::test(StarTable::class)->assertForbidden();
        Livewire::test(StarUseNotEnteredTable::class)->assertForbidden();
    }
})->with([
    'the super admin' => [Role::SuperAdmin, true],
    'a data clerk' => [Role::DataClerk, false],
    'agency staff' => [Role::AgencyStaff, false],
    'a content editor' => [Role::ContentEditor, false],
]);

it('keeps the figures but hides the buttons from an approver without star.manage', function () {
    Spatie\Permission\Models\Role::findByName(Role::OfpApprover->value)->revokePermissionTo(Permission::StarManage->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    Livewire::test(StarTable::class)
        ->assertSee('GEF-8')
        ->assertActionHidden(TestAction::make('setAllocation')->table($this->gef8));
    Livewire::test(StarUseNotEnteredTable::class)
        ->assertSee('Lake Victoria basin')
        ->assertActionHidden(TestAction::make('setStarUse')->table($this->lake));
    Livewire::test(ViewProject::class, ['record' => $this->lake->getRouteKey()])
        ->assertActionHidden('setStarUse');
});

it('puts STAR on the approvers’ dashboard, and leaves the project page as it was for a clerk', function () {
    $this->get('/admin')->assertOk()->assertSeeLivewire(StarTable::class)->assertSeeLivewire(StarUseNotEnteredTable::class);

    $this->actingAs(starScreenStaff(Role::DataClerk, 'Wanjiru Clerk'));

    $this->get('/admin')->assertOk()->assertDontSeeLivewire(StarTable::class);
    Livewire::test(ViewProject::class, ['record' => $this->lake->getRouteKey()])
        ->assertDontSee('STAR use')
        ->assertActionHidden('setStarUse');
});
