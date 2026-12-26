<?php

use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectSearch;
use App\Shared\DTOs\PublicFilterOption;
use App\Shared\DTOs\PublicProjectData;
use App\Shared\DTOs\PublicProjectQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->search = app(EloquentPublicProjectSearch::class);
    $this->find = fn (string $text): array => array_map(
        static fn (PublicProjectData $project): string => $project->gefId,
        $this->search->search(new PublicProjectQuery(text: $text)),
    );
    $this->undp = Agency::factory()->create(['code' => 'UNDP', 'name' => 'United Nations Development Programme']);
    $this->unep = Agency::factory()->create(['code' => 'UNEP', 'name' => 'United Nations Environment Programme']);
    $this->gef5 = Cycle::factory()->create(['code' => 'GEF-5', 'name' => 'GEF-5', 'starts_on' => '2010-07-01', 'ends_on' => '2014-06-30']);
    $this->gef7 = Cycle::factory()->create(['code' => 'GEF-7', 'name' => 'GEF-7', 'starts_on' => '2018-07-01', 'ends_on' => '2022-06-30']);
});

/** A published project with only the text a test gives it, so nothing else can match. */
function searchableProject(string $gefId, string $title, string $description = 'No further detail.', array $attributes = []): Project
{
    return Project::factory()->published()->create([
        'gef_project_id' => $gefId,
        'gef_title' => $title,
        'gef_description' => $description,
        'gef_focal_areas' => [],
        ...$attributes,
    ]);
}

it('finds other forms of a word', function () {
    searchableProject('101', 'Wetland conservation in the Tana delta');
    searchableProject('102', 'Restoration of degraded rangelands');

    expect(($this->find)('wetlands'))->toBe(['101'])
        ->and(($this->find)('restoring'))->toBe(['102']);
});

it('matches a phrase, leaves out a word after a minus and accepts "or"', function () {
    searchableProject('201', 'Sustainable land management', 'Reverses land degradation in drylands.');
    searchableProject('202', 'Coastal wetlands', 'Mangrove planting.');
    searchableProject('203', 'Inland wetlands', 'The degradation of land around lakes.');

    expect(($this->find)('"land degradation"'))->toBe(['201'])
        ->and(($this->find)('wetlands -coastal'))->toBe(['203'])
        ->and(($this->find)('mangrove or drylands'))->toEqualCanonicalizing(['201', '202']);
});

it('still matches part of a word in a title or GEF ID', function () {
    searchableProject('3017', 'Biodiversity mainstreaming');

    expect(($this->find)('bio'))->toBe(['3017'])
        ->and(($this->find)('301'))->toBe(['3017']);
});

it('lists the project a GEF ID names first', function (string $typed) {
    searchableProject('777', 'Scaling up the results of project 5404');
    searchableProject('5404', 'Wetland management');

    expect(($this->find)($typed)[0])->toBe('5404');
})->with(['5404', 'GEF 5404', 'GEF-5404', 'gef id 5404', 'GEF ID: 5404']);

it('finds projects by the short or full name of their implementing agency', function () {
    searchableProject('401', 'Mangroves')->implementingAgencies()->attach($this->undp);
    $executedOnly = searchableProject('402', 'Rangelands');
    $executedOnly->implementingAgencies()->attach($this->unep);
    $executedOnly->agencies()->attach($this->undp, ['role' => 'executing']);

    expect(($this->find)('UNDP'))->toBe(['401'])
        ->and(($this->find)('development programme'))->toBe(['401'])
        ->and(($this->find)('UNEP'))->toBe(['402']);
});

it('finds projects by focal area', function () {
    searchableProject('451', 'Lake basin', attributes: ['gef_focal_areas' => ['International Waters']]);
    searchableProject('452', 'Highland forests', attributes: ['gef_focal_areas' => ['Biodiversity']]);

    expect(($this->find)('international waters'))->toBe(['451']);
});

it('puts title matches before projects that match only in the description', function () {
    searchableProject('501', 'Community forestry', 'Charcoal.');
    searchableProject('502', 'Charcoal value chains', 'Forests.');
    searchableProject('503', 'Agroforestry', 'Some charcoal producers.');

    $found = ($this->find)('charcoal');

    expect($found[0])->toBe('502')
        ->and($found)->toEqualCanonicalizing(['501', '502', '503']);
});

it('narrows by cycle, focal area and agency, and combines them', function () {
    searchableProject('601', 'A wetlands', attributes: ['cycle_id' => $this->gef5->id, 'gef_focal_areas' => ['Biodiversity']])
        ->implementingAgencies()->attach($this->undp);
    searchableProject('602', 'B rangelands', attributes: ['cycle_id' => $this->gef5->id, 'gef_focal_areas' => ['Climate Change']])
        ->implementingAgencies()->attach($this->unep);
    searchableProject('603', 'C forests', attributes: ['cycle_id' => $this->gef7->id, 'gef_focal_areas' => ['Biodiversity', 'Climate Change']])
        ->implementingAgencies()->attach($this->undp);
    $ids = fn (PublicProjectQuery $query): array => array_map(static fn (PublicProjectData $p): string => $p->gefId, $this->search->search($query));

    expect($ids(new PublicProjectQuery(cycle: 'GEF-5')))->toBe(['601', '602'])
        ->and($ids(new PublicProjectQuery(agency: 'UNDP')))->toBe(['601', '603'])
        ->and($ids(new PublicProjectQuery(agency: 'United Nations Development Programme')))->toBe(['601', '603'])
        ->and($ids(new PublicProjectQuery(focalArea: 'Climate Change')))->toBe(['602', '603'])
        ->and($ids(new PublicProjectQuery(cycle: 'GEF-5', agency: 'UNDP')))->toBe(['601'])
        ->and($ids(new PublicProjectQuery(text: 'forests', focalArea: 'Biodiversity')))->toBe(['603'])
        ->and($ids(new PublicProjectQuery(status: 'unavailable')))->toBe(['601', '602', '603'])
        ->and($ids(new PublicProjectQuery(status: 'On Track')))->toBe([]);
});

it('builds the filter choices from published projects only, with counts', function () {
    searchableProject('701', 'A', attributes: ['cycle_id' => $this->gef7->id, 'gef_focal_areas' => ['Biodiversity']])
        ->implementingAgencies()->attach($this->undp);
    searchableProject('702', 'B', attributes: ['cycle_id' => $this->gef5->id, 'gef_focal_areas' => ['Climate Change', 'Biodiversity']])
        ->implementingAgencies()->attach([$this->undp->id, $this->unep->id]);
    $draftOnlyCycle = Cycle::factory()->create(['code' => 'GEF-9', 'starts_on' => '2026-07-01', 'ends_on' => '2030-06-30']);
    $draftOnlyAgency = Agency::factory()->create(['code' => 'FAO', 'name' => 'Food and Agriculture Organization']);
    Project::factory()->for($draftOnlyCycle)->implementedBy($draftOnlyAgency)->create(['gef_focal_areas' => ['Chemicals & Waste']]);
    $option = static fn (PublicFilterOption $o): array => [$o->value, $o->label, $o->projectCount];

    $options = $this->search->filterOptions();

    expect(array_map($option, $options->cycles))->toBe([['GEF-5', 'GEF-5', 1], ['GEF-7', 'GEF-7', 1]])
        ->and(array_map($option, $options->agencies))->toBe([
            ['UNDP', 'United Nations Development Programme', 2],
            ['UNEP', 'United Nations Environment Programme', 1],
        ])
        ->and(array_map($option, $options->focalAreas))->toBe([['Biodiversity', 'Biodiversity', 2], ['Climate Change', 'Climate Change', 1]])
        ->and(array_map($option, $options->statuses))->toBe([['unavailable', 'Unavailable', 2]]);
});

it('never lists a draft, whatever the search', function () {
    $draft = Project::factory()->for($this->gef5)->implementedBy($this->undp)
        ->create(['gef_project_id' => '901', 'gef_title' => 'Draft wetland project', 'gef_focal_areas' => ['Biodiversity']]);
    $queries = [
        new PublicProjectQuery,
        new PublicProjectQuery(text: 'wetland'),
        new PublicProjectQuery(text: '901'),
        new PublicProjectQuery(text: 'GEF 901'),
        new PublicProjectQuery(cycle: 'GEF-5'),
        new PublicProjectQuery(agency: 'UNDP'),
        new PublicProjectQuery(focalArea: 'Biodiversity'),
        new PublicProjectQuery(status: 'unavailable'),
    ];

    foreach ($queries as $query) {
        expect($this->search->search($query))->toBe([]);
    }

    $options = $this->search->filterOptions();

    expect([$options->cycles, $options->agencies, $options->focalAreas, $options->statuses])->each->toBe([])
        ->and($draft->fresh())->not->toBeNull();
});

it('leaves the database alone whatever a visitor types', function () {
    searchableProject('951', 'Cut emissions by 100% in towns');

    ($this->find)("'; drop table projects; --");
    ($this->find)("wetland') or 1=1 --");

    expect(Project::query()->count())->toBe(1)
        ->and(($this->find)('100%'))->toBe(['951'])
        ->and(($this->find)('_'))->toBe([]);
});
