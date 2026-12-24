<?php

use App\Modules\ProjectPortfolio\PublicData\Keywords;

it('recognises a search for one GEF ID', function (string $typed) {
    expect((new Keywords($typed))->gefId)->toBe('5404')
        ->and((new Keywords($typed))->namesGefId('5404'))->toBeTrue();
})->with(['5404', 'GEF 5404', 'GEF-5404', 'gef id 5404', 'GEF ID: 5404', 'GEF5404', 'GEF #5404']);

it('treats a single word as a possible GEF ID, ignoring case', function () {
    expect((new Keywords('demo-001'))->namesGefId('DEMO-001'))->toBeTrue()
        ->and((new Keywords('mangroves'))->namesGefId('5404'))->toBeFalse();
});

it('names no GEF ID when the text holds several words', function () {
    expect((new Keywords('mangrove restoration'))->gefId)->toBeNull()
        ->and((new Keywords('project 5404'))->gefId)->toBeNull();
});

it('makes %, _ and \\ match only themselves in a LIKE pattern', function () {
    expect((new Keywords('100%_\\'))->likeEscaped())->toBe('100\\%\\_\\\\');
});

it('splits the text into lower-case words without quotes', function () {
    expect((new Keywords('"Land  Degradation" Wetlands'))->words())->toBe(['land', 'degradation', 'wetlands'])
        ->and((new Keywords('""'))->words())->toBe([]);
});
