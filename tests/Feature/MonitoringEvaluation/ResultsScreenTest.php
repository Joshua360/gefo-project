<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\CountiesRelationManager;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\GefResultsRelationManager;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\IndicatorFiguresRelationManager;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\IndicatorsRelationManager;
use App\Modules\MonitoringEvaluation\Models\Indicator;
use App\Modules\MonitoringEvaluation\Models\IndicatorFigure;
use App\Modules\MonitoringEvaluation\Tracking\IndicatorFigures;
use App\Modules\MonitoringEvaluation\Tracking\Indicators;
use App\Modules\MonitoringEvaluation\Tracking\ProjectCounties;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages\ListProjects;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages\ViewProject;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\Models\County;
use App\Modules\ProjectPortfolio\Models\GefResult;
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
| The Results and Counties tabs on a project's page (step 7b): GEF's results
| beside the indicators staff track, the figures the agency reports, and
| the counties the project works in. The services behind them are tested on
| their own; these tests check the screens call them and show what they say.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    Filament::setCurrentPanel('admin');
    $this->travelTo('2026-12-24 09:00:00');
    FakeGefHosts::install();
    app(GefSync::class)->run(SyncTrigger::Console);

    $this->clerk = User::factory()->withTwoFactor()->create(['name' => 'Wanjiru Clerk']);
    $this->clerk->assignRole(Role::DataClerk->value);
    $this->actingAs($this->clerk);
    $this->naivasha = Project::query()->where('gef_project_id', '10589')->sole();
});

/** @param  class-string  $table */
function resultsTable(string $table, Project $project): Testable
{
    return Livewire::test($table, ['ownerRecord' => $project, 'pageClass' => ViewProject::class]);
}

function gefResultNamed(string $start): GefResult
{
    return GefResult::query()->where('indicator', 'like', $start.'%')->sole();
}

it("lists GEF's results and tracks one with GEF's values", function () {
    $restoration = gefResultNamed('Area of land and ecosystems');

    resultsTable(GefResultsRelationManager::class, $this->naivasha)
        ->assertCanSeeTableRecords(GefResult::query()->where('project_id', $this->naivasha->id)->get())
        ->assertSee('1 Jul 2023 to 31 Dec 2027')
        ->assertSee('1,413,610')
        ->assertSee('Metric Tons of CO₂e')
        ->assertSee('GEF data as of 20 Oct 2026')
        ->assertDontSee('Tracked')
        ->mountAction(TestAction::make('trackGefResult')->table($restoration))
        ->assertSchemaStateSet(['name' => 'Area of land and ecosystems under restoration', 'unit' => 'Hectares', 'target' => '1,600', 'target_date' => '2027-12-31'])
        ->callMountedAction()
        ->assertNotified('Indicator added.');

    expect(Indicator::query()->sole())
        ->name->toBe('Area of land and ecosystems under restoration')
        ->target->toBe('1600.0000')
        ->target_date->toBe('2027-12-31');

    resultsTable(GefResultsRelationManager::class, $this->naivasha)
        ->assertSee('Tracked')
        ->assertActionHidden(TestAction::make('trackGefResult')->table($restoration))
        ->assertActionVisible(TestAction::make('trackGefResult')->table(gefResultNamed('People benefiting')));
});

it('says when GEF lists no results', function () {
    resultsTable(GefResultsRelationManager::class, Project::query()->where('gef_project_id', '18')->sole())
        ->assertSee('No results from GEF')
        ->assertSee('GEF lists results only for its newer projects.');
});

it('adds an indicator, records figures and shows how far it has come', function () {
    resultsTable(IndicatorsRelationManager::class, $this->naivasha)
        ->assertSee('No indicators yet')
        ->callAction(TestAction::make('addIndicator')->table(), data: ['name' => 'Trees planted', 'unit' => 'Trees', 'target' => '20,000', 'target_date' => '2027-12-31'])
        ->assertHasNoFormErrors()
        ->assertNotified('Indicator added.');

    $indicator = Indicator::query()->sole();

    resultsTable(IndicatorsRelationManager::class, $this->naivasha)
        ->assertSee('No figure yet')
        ->callAction(TestAction::make('recordFigure')->table($indicator), data: ['as_of' => '2026-06-30', 'value' => '10,000', 'note' => 'PIR 2026'])
        ->assertHasNoFormErrors()
        ->assertNotified('Figure recorded.');

    resultsTable(IndicatorsRelationManager::class, $this->naivasha)
        ->assertCanSeeTableRecords([$indicator])
        ->assertSee('20,000')
        ->assertSee('by 31 Dec 2027')
        ->assertSee('10,000')
        ->assertSee('on 30 Jun 2026')
        ->assertSee('50.0%')
        ->assertDontSee('No figure yet')
        ->assertSee('Wanjiru Clerk');
});

it('flags an indicator with no target, and checks numbers before saving', function () {
    resultsTable(IndicatorsRelationManager::class, $this->naivasha)
        ->callAction(TestAction::make('addIndicator')->table(), data: ['name' => 'People benefiting', 'unit' => 'People', 'target' => 'lots'])
        ->assertHasFormErrors(['target' => 'regex']);

    resultsTable(IndicatorsRelationManager::class, $this->naivasha)
        ->callAction(TestAction::make('addIndicator')->table(), data: ['name' => 'People benefiting', 'unit' => 'People'])
        ->assertNotified('Indicator added.');

    resultsTable(IndicatorsRelationManager::class, $this->naivasha)
        ->assertSee('No target')
        ->callAction(TestAction::make('addIndicator')->table(), data: ['name' => 'PEOPLE BENEFITING', 'unit' => 'People'])
        ->assertNotified('GEF 10589 has an indicator called “PEOPLE BENEFITING” already. Nothing was changed.');

    expect(Indicator::query()->count())->toBe(1);
});

it('corrects and removes an indicator, warning that its figures go with it', function () {
    $indicator = app(Indicators::class)->add($this->clerk, $this->naivasha, 'Trees planted', 'Trees', null, '20000');
    app(IndicatorFigures::class)->record($this->clerk, $indicator, '2026-06-30', '10000');

    resultsTable(IndicatorsRelationManager::class, $this->naivasha)
        ->mountAction(TestAction::make('editIndicator')->table($indicator))
        ->assertSchemaStateSet(['name' => 'Trees planted', 'unit' => 'Trees', 'target' => '20,000'])
        ->fillForm(['target' => '25000'])
        ->callMountedAction()
        ->assertNotified('Indicator corrected.');

    expect($indicator->fresh()->target)->toBe('25000.0000');

    resultsTable(IndicatorsRelationManager::class, $this->naivasha)
        ->mountAction(TestAction::make('removeIndicator')->table($indicator))
        ->assertMountedActionModalSee('Its figure goes with it.')
        ->callMountedAction()
        ->assertNotified('Indicator removed.');

    expect(Indicator::query()->exists())->toBeFalse()
        ->and(IndicatorFigure::query()->exists())->toBeFalse();
});

it('lists the figures with where they come from, and corrects or removes one', function () {
    $indicator = app(Indicators::class)->add($this->clerk, $this->naivasha, 'Trees planted', 'Trees', null, '20000');
    $figures = app(IndicatorFigures::class);
    $june = $figures->record($this->clerk, $indicator, '2026-06-30', '10000', 'PIR 2026');
    $figures->record($this->clerk, $indicator, '2025-06-30', '4000');

    resultsTable(IndicatorFiguresRelationManager::class, $this->naivasha)
        ->assertSeeInOrder(['30 Jun 2026', '10,000 Trees', '50.0%', 'PIR 2026', '30 Jun 2025', '4,000 Trees', '20.0%'])
        ->callAction(TestAction::make('changeFigure')->table($june), data: ['as_of' => '2025-06-30', 'value' => '10000'])
        ->assertNotified('“Trees planted” has a figure for 30 Jun 2025 already. Change that one instead. Nothing was changed.');

    resultsTable(IndicatorFiguresRelationManager::class, $this->naivasha)
        ->callAction(TestAction::make('changeFigure')->table($june), data: ['as_of' => '2026-06-30', 'value' => '12,000', 'note' => 'PIR 2026, corrected'])
        ->assertNotified('Figure corrected.');

    expect($june->fresh()->getAttribute('value'))->toBe('12000.0000')
        ->and($june->fresh()->note)->toBe('PIR 2026, corrected');

    resultsTable(IndicatorFiguresRelationManager::class, $this->naivasha)
        ->callAction(TestAction::make('removeFigure')->table($june))
        ->assertNotified('Figure removed.');

    expect(IndicatorFigure::query()->count())->toBe(1);
});

it("chooses the project's counties, with GEF's places as a guide", function () {
    $mercury = Project::query()->where('gef_project_id', '9708')->sole();
    $ids = County::query()->whereIn('name', ['Vihiga', 'Migori', 'Kakamega'])->pluck('id')->all();

    resultsTable(CountiesRelationManager::class, $mercury)
        ->assertSee('No counties chosen yet')
        ->assertSee('GEF’s files give places, not counties. They list 3 places for this project: Kakamega (0.334000, 34.797000); Migori (-0.573610, 34.642280); Vihiga (0.535990, 34.792580).')
        ->callAction(TestAction::make('chooseCounties')->table(), data: ['counties' => $ids])
        ->assertHasNoFormErrors()
        ->assertNotified('Counties saved.');

    resultsTable(CountiesRelationManager::class, $mercury)
        ->assertCanSeeTableRecords(County::query()->whereKey($ids)->get())
        ->assertSeeInOrder(['Kakamega', 'Migori', 'Vihiga'])
        ->mountAction(TestAction::make('chooseCounties')->table())
        ->assertSchemaStateSet(fn (array $state): bool => collect($state['counties'])->map(fn ($id): int => (int) $id)->sort()->values()->all() === collect($ids)->sort()->values()->all());

    resultsTable(CountiesRelationManager::class, Project::query()->where('gef_project_id', '18')->sole())
        ->assertSee('GEF’s files list no places for this project.');
});

it('finds projects by county on the projects list', function () {
    $mercury = Project::query()->where('gef_project_id', '9708')->sole();
    $vihiga = County::query()->where('name', 'Vihiga')->sole();
    app(ProjectCounties::class)->choose($this->clerk, $mercury, [$vihiga->id]);

    Livewire::test(ListProjects::class)
        ->filterTable('county', $vihiga->id)
        ->assertCanSeeTableRecords([$mercury])
        ->assertCanNotSeeTableRecords([$this->naivasha]);
});

it('shows the results and counties tables, without their buttons, to someone who may only read them', function () {
    $indicator = app(Indicators::class)->add($this->clerk, $this->naivasha, 'Trees planted', 'Trees');
    $figure = app(IndicatorFigures::class)->record($this->clerk, $indicator, '2026-06-30', '10');
    $reader = User::factory()->withTwoFactor()->create();
    $reader->givePermissionTo([Permission::ProjectsViewInternal->value, Permission::ProjectsAccessAll->value]);
    $this->actingAs($reader);

    resultsTable(IndicatorsRelationManager::class, $this->naivasha)
        ->assertCanSeeTableRecords([$indicator])
        ->assertActionHidden(TestAction::make('addIndicator')->table())
        ->assertActionHidden(TestAction::make('recordFigure')->table($indicator))
        ->assertActionHidden(TestAction::make('editIndicator')->table($indicator))
        ->assertActionHidden(TestAction::make('removeIndicator')->table($indicator));

    resultsTable(IndicatorFiguresRelationManager::class, $this->naivasha)
        ->assertCanSeeTableRecords([$figure])
        ->assertActionHidden(TestAction::make('changeFigure')->table($figure))
        ->assertActionHidden(TestAction::make('removeFigure')->table($figure));

    resultsTable(GefResultsRelationManager::class, $this->naivasha)
        ->assertActionHidden(TestAction::make('trackGefResult')->table(gefResultNamed('People benefiting')));

    resultsTable(CountiesRelationManager::class, $this->naivasha)
        ->assertActionHidden(TestAction::make('chooseCounties')->table());
});

it('shows the tables only to those who may see the project’s internal page', function () {
    $tables = [IndicatorsRelationManager::class, IndicatorFiguresRelationManager::class, GefResultsRelationManager::class, CountiesRelationManager::class];
    $agencyStaff = User::factory()->withTwoFactor()->create();
    $agencyStaff->assignRole(Role::AgencyStaff->value);
    $editor = User::factory()->withTwoFactor()->create();
    $editor->assignRole(Role::ContentEditor->value);

    foreach ($tables as $table) {
        $this->actingAs($this->clerk);
        expect($table::canViewForRecord($this->naivasha, ViewProject::class))->toBeTrue();

        $this->actingAs($agencyStaff);
        expect($table::canViewForRecord($this->naivasha, ViewProject::class))->toBeFalse();

        $this->actingAs($editor);
        expect($table::canViewForRecord($this->naivasha, ViewProject::class))->toBeFalse();
    }
});
