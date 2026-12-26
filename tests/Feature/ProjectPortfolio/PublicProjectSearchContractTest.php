<?php

use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectSearch;
use App\Modules\ProjectPortfolio\PublicData\InMemoryPublicProjectSearch;
use App\Modules\PublicPortal\Services\FixturePublicData;
use App\Modules\PublicPortal\Services\FixturePublicProjectCatalog;
use App\Shared\Contracts\PublicProjectSearch;
use App\Shared\DTOs\PublicFilterOption;
use App\Shared\DTOs\PublicProjectData;
use App\Shared\DTOs\PublicProjectFilterOptions;
use App\Shared\DTOs\PublicProjectQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
| The same expectations for Joshua's sample data and for the database, so the
| projects page, the header search and the download behave the same whichever
| one is bound.
*/

uses(RefreshDatabase::class);

dataset('project searches', [
    'sample data' => fn (): PublicProjectSearch => new InMemoryPublicProjectSearch(
        app(FixturePublicProjectCatalog::class),
        app(FixturePublicData::class),
    ),
    'database' => function (): PublicProjectSearch {
        $gef7 = Cycle::factory()->create(['code' => 'GEF-7', 'name' => 'GEF-7', 'starts_on' => '2018-07-01', 'ends_on' => '2022-06-30']);
        $gef8 = Cycle::factory()->create(['code' => 'GEF-8', 'name' => 'GEF-8', 'starts_on' => '2022-07-01', 'ends_on' => '2026-06-30']);
        $undp = Agency::factory()->create(['code' => 'UNDP', 'name' => 'United Nations Development Programme']);
        $unep = Agency::factory()->create(['code' => 'UNEP', 'name' => 'United Nations Environment Programme']);

        Project::factory()->published()->for($gef8)->implementedBy($undp)
            ->create(['gef_project_id' => '10001', 'gef_title' => 'Sustainable landscape restoration', 'gef_focal_areas' => ['Biodiversity', 'Land Degradation']]);
        Project::factory()->published()->for($gef7)->implementedBy($unep)
            ->create(['gef_project_id' => '10002', 'gef_title' => 'Climate resilience and adaptation', 'gef_focal_areas' => ['Climate Change']]);
        Project::factory()->published()->for($gef8)->implementedBy($undp)->implementedBy($unep)
            ->create(['gef_project_id' => '10003', 'gef_title' => 'Integrated water resource management', 'gef_focal_areas' => ['International Waters']]);
        Project::factory()->for($gef8)->implementedBy($undp)
            ->create(['gef_project_id' => '10004', 'gef_title' => 'Draft dryland project', 'gef_focal_areas' => ['Chemicals & Waste']]);

        return app(EloquentPublicProjectSearch::class);
    },
]);

/**
 * @param  list<PublicProjectData>  $projects
 * @return list<string>
 */
function searchGefIds(array $projects): array
{
    return array_map(static fn (PublicProjectData $project): string => $project->gefId, $projects);
}

it('lists every published project by title when there are no keywords', function (PublicProjectSearch $search) {
    $projects = $search->search(new PublicProjectQuery);
    $titles = array_map(static fn (PublicProjectData $project): string => $project->title, $projects);
    $sorted = $titles;
    usort($sorted, strcasecmp(...));

    expect($projects)->toHaveCount(3)
        ->and(array_is_list($projects))->toBeTrue()
        ->and($titles)->toBe($sorted)
        ->and(searchGefIds($projects))->not->toContain('10004');
})->with('project searches');

it('finds a project by a word of its title, in any case', function (PublicProjectSearch $search) {
    foreach ($search->search(new PublicProjectQuery) as $project) {
        $word = mb_strtoupper(explode(' ', $project->title)[0]);

        expect(searchGefIds($search->search(new PublicProjectQuery(text: $word))))->toContain($project->gefId);
    }

    expect($search->search(new PublicProjectQuery(text: 'no project mentions this')))->toBe([]);
})->with('project searches');

it('lists the project a GEF ID names first', function (PublicProjectSearch $search) {
    foreach ($search->search(new PublicProjectQuery) as $project) {
        expect($search->search(new PublicProjectQuery(text: $project->gefId))[0]->gefId)->toBe($project->gefId);
    }
})->with('project searches');

it('gives each filter choice exactly the projects it counts', function (PublicProjectSearch $search) {
    $options = $search->filterOptions();
    $checks = [
        'cycle' => [$options->cycles, static fn (PublicProjectData $p, PublicFilterOption $o): bool => $p->cycle === $o->value],
        'focalArea' => [$options->focalAreas, static fn (PublicProjectData $p, PublicFilterOption $o): bool => in_array($o->value, $p->focalAreas, true)],
        'agency' => [$options->agencies, static fn (PublicProjectData $p, PublicFilterOption $o): bool => in_array($o->label, $p->implementingAgencies, true)],
        'status' => [$options->statuses, static fn (PublicProjectData $p, PublicFilterOption $o): bool => ($p->implementationStatus ?? PublicProjectFilterOptions::NO_STATUS_VALUE) === $o->value],
    ];

    foreach ($checks as $filter => [$choices, $has]) {
        expect($choices)->not->toBeEmpty();

        foreach ($choices as $option) {
            $projects = $search->search(new PublicProjectQuery(...[$filter => $option->value]));

            expect($projects)->toHaveCount($option->projectCount);

            foreach ($projects as $project) {
                expect($has($project, $option))->toBeTrue();
            }
        }
    }

    $cycleTotal = array_sum(array_map(static fn (PublicFilterOption $o): int => $o->projectCount, $options->cycles));
    expect($cycleTotal)->toBe(count($search->search(new PublicProjectQuery)));
})->with('project searches');

it('sorts the cycle choices oldest first and the others by label', function (PublicProjectSearch $search) {
    $options = $search->filterOptions();
    $labels = static fn (array $choices): array => array_map(static fn (PublicFilterOption $o): string => $o->label, $choices);

    expect(array_map(static fn (PublicFilterOption $o): string => $o->value, $options->cycles))->toBe(['GEF-7', 'GEF-8']);

    foreach ([$options->focalAreas, $options->agencies, $options->statuses] as $choices) {
        $sorted = $labels($choices);
        usort($sorted, strcasecmp(...));

        expect($labels($choices))->toBe($sorted);
    }
})->with('project searches');

it('combines filters', function (PublicProjectSearch $search) {
    $options = $search->filterOptions();
    $cycle = $options->cycles[array_key_last($options->cycles)]->value;

    foreach ($options->agencies as $agency) {
        $both = searchGefIds($search->search(new PublicProjectQuery(cycle: $cycle, agency: $agency->value)));
        $inCycle = searchGefIds($search->search(new PublicProjectQuery(cycle: $cycle)));
        $byAgency = searchGefIds($search->search(new PublicProjectQuery(agency: $agency->value)));

        expect($both)->toBe(array_values(array_intersect($inCycle, $byAgency)));
    }
})->with('project searches');

it('matches nothing for a filter value no published project has', function (PublicProjectSearch $search) {
    expect($search->search(new PublicProjectQuery(cycle: 'GEF-0')))->toBe([])
        ->and($search->search(new PublicProjectQuery(focalArea: 'No such focal area')))->toBe([])
        ->and($search->search(new PublicProjectQuery(agency: 'No such agency')))->toBe([])
        ->and($search->search(new PublicProjectQuery(status: 'No such status')))->toBe([]);
})->with('project searches');

it('treats anything a visitor types as plain text', function (PublicProjectSearch $search) {
    foreach (['%', '_', "'; drop table projects; --", '"', '-', 'or', '!', '&|', ':*', '\\', "\0", "\xFF\xFE", '(((', 'a <-> b', str_repeat('wetland ', 500)] as $typed) {
        expect($search->search(new PublicProjectQuery(text: $typed)))->toBeArray();
    }

    expect($search->search(new PublicProjectQuery))->toHaveCount(3);
})->with('project searches');
