<?php

use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidActivity;
use App\Modules\ProjectPortfolio\GefSync\Parsing\FeedValues;

it('cleans text the way GEF writes it', function (?string $raw, ?string $clean) {
    expect(FeedValues::text($raw))->toBe($clean);
})->with([
    'trailing spaces' => ['World Bank ', 'World Bank'],
    'a tab in the middle' => ["Actual\t Completion Date ", 'Actual Completion Date'],
    'double spaces' => ['Conservation  Management', 'Conservation Management'],
    '"NA" means missing' => ['NA ', null],
    '"N/A" means missing' => ['n/a', null],
    'only spaces' => ['  ', null],
    'nothing' => [null, null],
]);

it('unwraps sector names', function (string $raw, string $name) {
    expect(FeedValues::sectorName($raw))->toBe($name);
})->with([
    'wrapped' => ['+![cdata[Biodiversity]]+', 'Biodiversity'],
    'wrapped, with spaces' => [' +![cdata[Forestry development ]]+ ', 'Forestry development'],
    'not wrapped' => ['Chemicals', 'Chemicals'],
]);

it('reads amounts with trailing spaces as cents', function (string $raw, int $cents, string $amount) {
    expect(FeedValues::cents($raw, 'commitment'))->toBe($cents)
        ->and(FeedValues::amount($cents))->toBe($amount);
})->with([
    'whole dollars' => ['725000  ', 72500000, '725000.00'],
    'two decimals' => ['241666.67 ', 24166667, '241666.67'],
    'one decimal' => ['0.5', 50, '0.50'],
    'zero' => ['0', 0, '0.00'],
]);

it('refuses amounts it would have to guess', function (string $raw) {
    expect(fn () => FeedValues::cents($raw, 'commitment'))->toThrow(InvalidActivity::class, 'is not an amount');
})->with(['negative' => '-5', 'thousands separator' => '1,000', 'text' => 'abc', 'empty' => '', 'three decimals' => '1.005']);

it('reads negative amounts, which reverse a payment', function (string $raw, int $cents, string $amount) {
    expect(FeedValues::signedCents($raw, 'disbursement'))->toBe($cents)
        ->and(FeedValues::amount($cents))->toBe($amount);
})->with([
    'a reversal' => ['-2339893  ', -233989300, '-2339893.00'],
    'less than a dollar' => ['-0.5', -50, '-0.50'],
    'a payment' => ['368307  ', 36830700, '368307.00'],
]);

it('refuses negative amounts it would have to guess', function (string $raw) {
    expect(fn () => FeedValues::signedCents($raw, 'disbursement'))->toThrow(InvalidActivity::class, 'is not an amount');
})->with(['two signs' => '--5', 'a sign alone' => '-', 'a plus sign' => '+5', 'a space after the sign' => '- 5']);

it('reads result values with four decimals, and a missing one as unknown, not zero', function (?string $raw, ?string $value) {
    expect(FeedValues::quantity($raw, 'result target'))->toBe($value);
})->with([
    'a whole number' => ['1600', '1600.0000'],
    'trailing spaces' => ['6414261  ', '6414261.0000'],
    'decimals' => ['12.5', '12.5000'],
    'zero' => ['0', '0.0000'],
    'missing' => ['', null],
    'no attribute at all' => [null, null],
]);

it('refuses result values it would have to guess', function (string $raw) {
    expect(fn () => FeedValues::quantity($raw, 'result target'))->toThrow(InvalidActivity::class, "its result target \"{$raw}\" is not a number");
})->with(['thousands separator' => '1,600', 'text' => 'NA', 'five decimals' => '1.00001']);

it('reads dates and refuses impossible ones', function () {
    expect(FeedValues::date('2000-03-22', 'start date'))->toBe('2000-03-22')
        ->and(FeedValues::date('2000-03-22T10:00:00', 'start date'))->toBe('2000-03-22')
        ->and(FeedValues::date(' ', 'start date'))->toBeNull()
        ->and(fn () => FeedValues::date('2000-02-30', 'start date'))->toThrow(InvalidActivity::class, 'start date "2000-02-30" is not a date')
        ->and(fn () => FeedValues::date('22/03/2000', 'start date'))->toThrow(InvalidActivity::class);
});

it('reads percentages with four decimals', function () {
    expect(FeedValues::percent('5.737', 'share'))->toBe('5.7370')
        ->and(FeedValues::percent('100', 'share'))->toBe('100.0000')
        ->and(FeedValues::percent('0', 'share'))->toBe('0.0000')
        ->and(FeedValues::percent('', 'share'))->toBeNull()
        ->and(fn () => FeedValues::percent('101', 'share'))->toThrow(InvalidActivity::class)
        ->and(fn () => FeedValues::percent('-1', 'share'))->toThrow(InvalidActivity::class);
});

it('reads a point as latitude and longitude', function () {
    expect(FeedValues::point('-1.28333 36.81667'))->toBe(['-1.283330', '36.816670'])
        ->and(FeedValues::point('1 38'))->toBe(['1.000000', '38.000000'])
        ->and(FeedValues::point(''))->toBeNull()
        ->and(fn () => FeedValues::point('95 10'))->toThrow(InvalidActivity::class)
        ->and(fn () => FeedValues::point('Nairobi'))->toThrow(InvalidActivity::class);
});

it('reads when a file was generated', function () {
    expect(FeedValues::generatedOn('2026-10-20T12:14:12'))->toBe('2026-10-20')
        ->and(FeedValues::generatedAt('2026-10-20T12:14:12'))->toBe('2026-10-20 12:14:12')
        ->and(FeedValues::generatedAt('2026-10-20'))->toBeNull()
        ->and(FeedValues::generatedAt('2026-10-20T25:00:00'))->toBeNull()
        ->and(FeedValues::generatedOn('yesterday'))->toBeNull()
        ->and(FeedValues::generatedOn(null))->toBeNull();
});
