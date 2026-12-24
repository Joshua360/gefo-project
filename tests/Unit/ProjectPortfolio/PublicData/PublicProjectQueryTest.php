<?php

use App\Shared\DTOs\PublicProjectQuery;

it('trims each value and treats a blank one as no filter', function () {
    $query = new PublicProjectQuery(text: '  wetlands  ', cycle: ' GEF-8 ', focalArea: '   ', agency: '', status: null);

    expect($query->text)->toBe('wetlands')
        ->and($query->cycle)->toBe('GEF-8')
        ->and($query->focalArea)->toBeNull()
        ->and($query->agency)->toBeNull()
        ->and($query->status)->toBeNull();
});

it('turns control characters and runs of spaces into one space', function () {
    expect((new PublicProjectQuery(text: "mangrove\0\t\r\n roots\u{00A0}\u{00A0}Lamu"))->text)->toBe('mangrove roots Lamu');
});

it('replaces bytes that are not UTF-8, which PostgreSQL would refuse', function () {
    $text = (new PublicProjectQuery(text: "wet\xFF\xFElands"))->text;

    expect($text)->not->toBeNull()
        ->and(mb_check_encoding((string) $text, 'UTF-8'))->toBeTrue();
});

it('cuts the keywords to 120 characters, counting letters rather than bytes', function () {
    $query = new PublicProjectQuery(text: str_repeat('é', 200), agency: str_repeat('a', 200));

    expect($query->text)->toBe(str_repeat('é', PublicProjectQuery::MAX_TEXT_LENGTH))
        ->and($query->agency)->toBe(str_repeat('a', 200));
});

it('reads the names the public forms use and ignores everything else', function () {
    $query = PublicProjectQuery::fromInput([
        'q' => 'wetlands',
        'cycle' => 'GEF-8',
        'focal' => 'Biodiversity',
        'agency' => 'UNDP',
        'status' => 'unavailable',
        'page' => '2',
    ]);

    expect($query)->toEqual(new PublicProjectQuery(text: 'wetlands', cycle: 'GEF-8', focalArea: 'Biodiversity', agency: 'UNDP', status: 'unavailable'));
});

it('ignores a value that is not a string, such as ?q[]=x', function () {
    expect(PublicProjectQuery::fromInput(['q' => ['x'], 'cycle' => 8, 'agency' => null, 'focal' => true]))
        ->toEqual(new PublicProjectQuery);
});

it('gives back the filters in use, for a link to the same list', function () {
    $query = new PublicProjectQuery(text: 'wetlands', agency: 'UNDP');

    expect($query->toInput())->toBe(['q' => 'wetlands', 'agency' => 'UNDP'])
        ->and(PublicProjectQuery::fromInput($query->toInput()))->toEqual($query)
        ->and((new PublicProjectQuery)->toInput())->toBe([]);
});
