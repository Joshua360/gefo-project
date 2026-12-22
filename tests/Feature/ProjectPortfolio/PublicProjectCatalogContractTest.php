<?php

use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectCatalog;
use App\Modules\PublicPortal\Services\FixturePublicProjectCatalog;
use App\Shared\Contracts\PublicProjectCatalog;
use App\Shared\DTOs\PublicProjectData;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
| The same expectations for Joshua's sample data and for the database, so the
| public pages behave the same whichever one is bound.
*/

uses(RefreshDatabase::class);

dataset('project catalogs', [
    'sample data' => fn (): PublicProjectCatalog => app(FixturePublicProjectCatalog::class),
    'database' => function (): PublicProjectCatalog {
        $gef8 = Cycle::factory()->create(['code' => 'GEF-8']);
        $gef7 = Cycle::factory()->create(['code' => 'GEF-7']);
        $agency = Agency::factory()->create();

        Project::factory()->published()->for($gef8)->implementedBy($agency)->create(['gef_title' => 'Sustainable Landscape Restoration']);
        Project::factory()->published()->for($gef7)->implementedBy($agency)->create(['gef_title' => 'Climate Resilience and Adaptation']);
        Project::factory()->published()->for($gef8)->create(['gef_title' => 'Integrated Water Resource Management']);

        return app(EloquentPublicProjectCatalog::class);
    },
]);

/**
 * @param  list<PublicProjectData>  $projects
 * @return list<string>
 */
function catalogGefIds(array $projects): array
{
    return array_map(static fn (PublicProjectData $project): string => $project->gefId, $projects);
}

it('lists projects as a plain list of public project data', function (PublicProjectCatalog $catalog) {
    $projects = $catalog->listPublished();

    expect($projects)->not->toBeEmpty()
        ->and(array_is_list($projects))->toBeTrue()
        ->and($projects)->each->toBeInstanceOf(PublicProjectData::class);
})->with('project catalogs');

it('finds every listed project by its GEF ID', function (PublicProjectCatalog $catalog) {
    foreach ($catalog->listPublished() as $project) {
        expect($catalog->findPublishedByGefId($project->gefId))->toEqual($project);
    }
})->with('project catalogs');

it('finds nothing for an unknown GEF ID', function (PublicProjectCatalog $catalog) {
    expect($catalog->findPublishedByGefId('no-such-project'))->toBeNull();
})->with('project catalogs');

it('filters by cycle, keeping the order', function (PublicProjectCatalog $catalog) {
    $all = $catalog->listPublished();

    foreach (array_unique(array_map(static fn (PublicProjectData $p): string => $p->cycle, $all)) as $cycle) {
        $inCycle = array_values(array_filter($all, static fn (PublicProjectData $p): bool => $p->cycle === $cycle));

        expect($catalog->listPublished(cycle: $cycle))->toEqual($inCycle);
    }

    expect($catalog->listPublished(cycle: 'GEF-0'))->toBe([]);
})->with('project catalogs');

it('searches titles and GEF IDs, ignoring case', function (PublicProjectCatalog $catalog) {
    $project = $catalog->listPublished()[0];
    $firstWord = mb_strtoupper(explode(' ', $project->title)[0]);

    expect(catalogGefIds($catalog->listPublished(search: $firstWord)))->toContain($project->gefId)
        ->and(catalogGefIds($catalog->listPublished(search: $project->gefId)))->toContain($project->gefId)
        ->and($catalog->listPublished(search: 'no project has this in its title'))->toBe([]);
})->with('project catalogs');

it('treats a blank search and an empty cycle as no filter', function (PublicProjectCatalog $catalog) {
    expect($catalog->listPublished(search: '   ', cycle: ''))->toEqual($catalog->listPublished());
})->with('project catalogs');
