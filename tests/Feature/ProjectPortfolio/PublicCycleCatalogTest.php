<?php

use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicCycleCatalog;
use App\Modules\PublicPortal\Services\FixturePublicData;
use App\Modules\PublicPortal\Services\FixturePublicProjectCatalog;
use App\Shared\Contracts\PublicCycleCatalog;
use App\Shared\DTOs\PublicCycleData;
use App\Shared\DTOs\PublicProjectData;
use Database\Seeders\CycleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
| The same expectations for Joshua's sample cycles and for the database, so the
| cycle pages behave the same whichever one is bound.
*/

uses(RefreshDatabase::class);

dataset('cycle catalogs', [
    'sample data' => fn (): PublicCycleCatalog => app(FixturePublicData::class),
    'database' => function (): PublicCycleCatalog {
        app(CycleSeeder::class)->run();

        return app(EloquentPublicCycleCatalog::class);
    },
]);

/**
 * @param  list<PublicCycleData>  $cycles
 * @return list<string>
 */
function cycleCodes(array $cycles): array
{
    return array_map(static fn (PublicCycleData $cycle): string => $cycle->code, $cycles);
}

it('lists cycles as a plain list of public cycle data', function (PublicCycleCatalog $catalog) {
    $cycles = $catalog->listCycles();

    expect($cycles)->not->toBeEmpty()
        ->and(array_is_list($cycles))->toBeTrue()
        ->and($cycles)->each->toBeInstanceOf(PublicCycleData::class);
})->with('cycle catalogs');

it('gives every cycle a unique code that the cycle page accepts', function (PublicCycleCatalog $catalog) {
    $codes = cycleCodes($catalog->listCycles());

    expect(array_values(array_unique($codes)))->toBe($codes);

    foreach ($codes as $code) {
        expect(route('gef.portal.cycles.show', $code))->toEndWith('/portal/cycles/'.$code);
    }
})->with('cycle catalogs');

it('has a cycle for every sample project', function () {
    $projectCycles = array_map(static fn (PublicProjectData $project): string => $project->cycle, app(FixturePublicProjectCatalog::class)->listPublished());

    expect(array_diff($projectCycles, cycleCodes(app(FixturePublicData::class)->listCycles())))->toBeEmpty();
});

it('lists the cycles in the database oldest first, with their names', function () {
    $this->seed(CycleSeeder::class);

    $cycles = app(EloquentPublicCycleCatalog::class)->listCycles();

    expect(cycleCodes($cycles))->toBe(['PILOT', 'GEF-1', 'GEF-2', 'GEF-3', 'GEF-4', 'GEF-5', 'GEF-6', 'GEF-7', 'GEF-8', 'GEF-9'])
        ->and($cycles[0])->toEqual(new PublicCycleData(code: 'PILOT', name: 'Pilot phase'));
});

it('refuses a cycle code that the cycle page would not accept', function (string $code) {
    Cycle::factory()->create(['code' => $code]);
})->with([
    'lower case' => 'gef-8',
    'a space' => 'GEF 8',
    'a slash' => 'GEF/8',
    'a leading digit' => '8-GEF',
    'a trailing hyphen' => 'GEF-',
    'two hyphens' => 'GEF--8',
])->throws(QueryException::class, 'cycles_code_format');
