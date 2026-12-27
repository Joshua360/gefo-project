<?php

use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectCatalog;
use App\Shared\DTOs\PublicProjectData;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->catalog = app(EloquentPublicProjectCatalog::class);
});

it('never shows a draft project, in the list, a search or a lookup', function () {
    $draft = Project::factory()->create(['gef_title' => 'Unpublished wetlands project']);
    Project::factory()->published()->create(['gef_title' => 'Published wetlands project']);

    expect(array_column($this->catalog->listPublished(), 'title'))->toBe(['Published wetlands project'])
        ->and($this->catalog->listPublished(search: 'Unpublished'))->toBe([])
        ->and($this->catalog->findPublishedByGefId($draft->gef_project_id))->toBeNull();
});

it('maps a project to the public data the pages show', function () {
    $undp = Agency::factory()->create(['name' => 'United Nations Development Programme']);
    $fao = Agency::factory()->create(['name' => 'Food and Agriculture Organization of the United Nations']);
    $ministry = Agency::factory()->create(['name' => 'Ministry of Environment']);

    $project = Project::factory()->published()
        ->for(Cycle::factory()->create(['code' => 'GEF-7']))
        ->implementedBy($undp)
        ->implementedBy($fao)
        ->executedBy($ministry)
        ->create([
            'gef_project_id' => '10234',
            'gef_title' => 'Lake Victoria basin restoration',
            'gef_description' => 'Restores degraded land around the lake.',
            'gef_stage' => ProjectStage::UnderImplementation,
            'gef_focal_areas' => ['Land Degradation', 'Biodiversity'],
            'gef_grant_usd' => '5000000.00',
            'gef_co_financing_usd' => '12500000.50',
            'gef_start_date' => '2021-03-01',
            'gef_end_date' => '2026-02-28',
            'gef_source_as_of' => '2026-10-20',
        ]);

    $data = $this->catalog->findPublishedByGefId($project->gef_project_id);

    expect($data)->not->toBeNull()
        ->and($data->gefId)->toBe('10234')
        ->and($data->title)->toBe('Lake Victoria basin restoration')
        ->and($data->cycle)->toBe('GEF-7')
        ->and($data->description)->toBe('Restores degraded land around the lake.')
        ->and($data->focalAreas)->toBe(['Land Degradation', 'Biodiversity'])
        // Implementing agencies only, in alphabetical order; the executing partner is left out.
        ->and($data->implementingAgencies)->toBe(['Food and Agriculture Organization of the United Nations', 'United Nations Development Programme'])
        ->and($data->approvalStage)->toBe('Under implementation')
        ->and($data->implementationStatus)->toBeNull()
        ->and($data->gefGrantUsd)->toBe('5000000.00')
        ->and($data->coFinancingUsd)->toBe('12500000.50')
        ->and($data->startDate)->toBe('2021-03-01')
        ->and($data->endDate)->toBe('2026-02-28')
        ->and($data->sourceAsOf)->toBe('2026-10-20')
        // A project GEF's project database doesn't list, with no share from IATI: national (J1).
        ->and($data->scope)->toBe('national')
        ->and($data->countries)->toBe([]);
});

it('says whether a project is Kenya’s alone, and which countries share it (J1)', function (array $attributes, string $scope, array $countries) {
    $project = Project::factory()->published()->create($attributes);

    expect($this->catalog->findPublishedByGefId($project->gef_project_id))
        ->scope->toBe($scope)
        ->countries->toBe($countries)
        // The grant stays the whole project's.
        ->gefGrantUsd->toBe($project->gef_grant_usd);
})->with([
    'national, from GEF’s database' => [['gef_scope' => ProjectScope::National, 'gef_countries' => ['Kenya']], 'national', ['Kenya']],
    'regional' => [['gef_scope' => ProjectScope::Regional, 'gef_countries' => ['Kenya', 'Tanzania', 'Uganda'], 'gef_kenya_share_percent' => '30.0884'], 'regional', ['Kenya', 'Tanzania', 'Uganda']],
    'global' => [['gef_scope' => ProjectScope::Global, 'gef_countries' => ['Brazil', 'Kenya']], 'global', ['Brazil', 'Kenya']],
    'only in IATI, with part of it Kenya’s' => [['gef_scope' => null, 'gef_kenya_share_percent' => '20.4374'], 'regional', []],
    'only in IATI, all of it Kenya’s' => [['gef_scope' => null, 'gef_kenya_share_percent' => '100'], 'national', []],
]);

it('takes a project for Kenya’s alone when the data leaves out its scope and countries, as the demonstration data does (J1)', function () {
    $data = new PublicProjectData(
        gefId: '1',
        title: 'A project',
        cycle: 'GEF-8',
        description: '',
        focalAreas: [],
        implementingAgencies: [],
        approvalStage: 'Approved',
        implementationStatus: null,
    );

    expect($data->scope)->toBe('national')
        ->and($data->countries)->toBe([]);
});

it('fills gaps with what the pages expect', function () {
    $project = Project::factory()->published()->create([
        'cycle_id' => null,
        'gef_description' => null,
        'gef_grant_usd' => null,
        'gef_start_date' => null,
        'gef_end_date' => null,
    ]);

    $data = $this->catalog->findPublishedByGefId($project->gef_project_id);

    expect($data->cycle)->toBe('')
        ->and($data->description)->toBe('')
        ->and($data->implementingAgencies)->toBe([])
        ->and($data->gefGrantUsd)->toBeNull()
        ->and($data->startDate)->toBeNull();
});

it('matches % and _ in a search literally, not as wildcards', function () {
    Project::factory()->published()->create(['gef_title' => 'Cut emissions by 100% in towns']);
    Project::factory()->published()->create(['gef_title' => 'Clean cooking for schools']);

    expect(array_column($this->catalog->listPublished(search: '100%'), 'title'))->toBe(['Cut emissions by 100% in towns'])
        ->and($this->catalog->listPublished(search: '%'))->toHaveCount(1)
        ->and($this->catalog->listPublished(search: '_'))->toBe([]);
});

it('lists projects in title order', function () {
    Project::factory()->published()->create(['gef_title' => 'Wetlands']);
    Project::factory()->published()->create(['gef_title' => 'Biodiversity']);
    Project::factory()->published()->create(['gef_title' => 'Mangroves']);

    expect(array_column($this->catalog->listPublished(), 'title'))->toBe(['Biodiversity', 'Mangroves', 'Wetlands']);
});
