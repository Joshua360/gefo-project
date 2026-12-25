<?php

use App\Modules\ProjectPortfolio\Support\Quantity;

it('writes numbers the way the database stores them', function (string $number, string $stored) {
    expect(Quantity::normal($number))->toBe($stored);
})->with([
    'a whole number' => ['1600', '1600.0000'],
    'decimals' => ['12.5', '12.5000'],
    'four decimals' => ['0.0001', '0.0001'],
    'leading zeros' => ['007', '7.0000'],
    'a fall' => ['-3.25', '-3.2500'],
    'minus zero is zero' => ['-0.0', '0.0000'],
    'spaces around it' => [' 6414261 ', '6414261.0000'],
    'the most whole digits' => ['99999999999999999999', '99999999999999999999.0000'],
]);

it('refuses anything that is not a plain number', function (string $number) {
    expect(fn () => Quantity::normal($number))->toThrow(InvalidArgumentException::class);
})->with([
    'five decimals' => '1.00001',
    'thousands separators' => '1,600',
    'text' => 'many',
    'empty' => '',
    'a lone minus' => '-',
    'two signs' => '--5',
    'a space after the minus' => '- 5',
    'a trailing point' => '5.',
    'too many digits' => '123456789012345678901',
]);

it('shows numbers as staff read them', function (mixed $stored, string $shown) {
    expect(Quantity::show($stored))->toBe($shown);
})->with([
    'thousands' => ['19000.0000', '19,000'],
    'millions' => ['13800000.0000', '13,800,000'],
    'decimals kept, trailing zeros dropped' => ['12.5000', '12.5'],
    'zero' => ['0.0000', '0'],
    'a fall' => ['-1234.2500', '-1,234.25'],
    'an integer' => [3200, '3,200'],
    'nothing' => [null, ''],
    'not a number' => ['abc', ''],
]);

it('shows a number with its unit', function () {
    expect(Quantity::withUnit('1600.0000', 'Hectares'))->toBe('1,600 Hectares')
        ->and(Quantity::withUnit('1600.0000', null))->toBe('1,600')
        ->and(Quantity::withUnit(null, 'Hectares'))->toBe('');
});

it('measures progress from the baseline to the target', function (?string $baseline, ?string $target, ?string $actual, ?string $progress) {
    expect(Quantity::progress($baseline, $target, $actual))->toBe($progress);
})->with([
    'from zero' => [null, '19000.0000', '58704.0000', '309.0%'],
    'half way' => [null, '1600.0000', '800.0000', '50.0%'],
    'from a baseline' => ['100.0000', '200.0000', '150.0000', '50.0%'],
    'an indicator that should fall' => ['100.0000', '60.0000', '80.0000', '50.0%'],
    'moving away from the target' => ['100.0000', '60.0000', '110.0000', '-25.0%'],
    'no target' => [null, null, '5.0000', null],
    'no figure' => [null, '1600.0000', null, null],
    'a target of zero from zero' => [null, '0.0000', '5.0000', null],
]);
