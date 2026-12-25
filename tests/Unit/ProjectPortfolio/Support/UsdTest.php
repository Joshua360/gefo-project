<?php

use App\Modules\ProjectPortfolio\Support\Usd;

it('reads amounts as cents and writes them back the way the database stores them', function (string $amount, int $cents, string $stored) {
    expect(Usd::cents($amount))->toBe($cents)
        ->and(Usd::amount($cents))->toBe($stored);
})->with([
    'whole dollars' => ['725000', 72500000, '725000.00'],
    'two decimals' => ['241666.67', 24166667, '241666.67'],
    'one decimal' => ['0.5', 50, '0.50'],
    'a reversal' => ['-2339893.00', -233989300, '-2339893.00'],
    'less than a dollar back' => ['-0.05', -5, '-0.05'],
]);

it('refuses anything that is not dollars and cents', function (string $amount) {
    expect(fn () => Usd::cents($amount))->toThrow(InvalidArgumentException::class);
})->with(['three decimals' => '1.005', 'thousands separator' => '1,000', 'text' => 'abc', 'empty' => '', 'two signs' => '--5', 'too many digits' => '12345678901234']);

it('shows amounts as staff read them', function () {
    expect(Usd::format(257759100))->toBe('USD 2,577,591.00')
        ->and(Usd::format(-233989300))->toBe('USD -2,339,893.00')
        ->and(Usd::format(5))->toBe('USD 0.05')
        ->and(Usd::show('368307.00'))->toBe('USD 368,307.00')
        ->and(Usd::show(0))->toBe('USD 0.00')
        ->and(Usd::show(null))->toBe('');
});

it('says what share one amount is of another, when there is something to compare with', function () {
    expect(Usd::share(257759100, 420000000))->toBe('61.4%')
        ->and(Usd::share(552022500, 551761800))->toBe('100.0%')
        ->and(Usd::share(0, 420000000))->toBe('0.0%')
        ->and(Usd::share(100, null))->toBeNull()
        ->and(Usd::share(100, 0))->toBeNull();
});
