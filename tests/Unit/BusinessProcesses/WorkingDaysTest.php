<?php

use App\Modules\BusinessProcesses\Approvals\WorkingDays;
use Carbon\CarbonImmutable;
use Illuminate\Config\Repository;

/*
| Working days for Approvals' deadlines and the digest (step 9d): Monday to
| Friday in Nairobi time, less the holidays the settings list.
*/

function workingDays(string $holidays = ''): WorkingDays
{
    return WorkingDays::fromConfig(new Repository([
        'gef_approvals' => ['holidays' => $holidays],
        'gef_staff' => ['display_timezone' => 'Africa/Nairobi'],
    ]));
}

function utc(string $moment): CarbonImmutable
{
    return CarbonImmutable::parse($moment, 'UTC');
}

it('counts Monday to Friday in Nairobi time', function (string $moment, bool $working) {
    expect(workingDays()->isWorkingDay(utc($moment)))->toBe($working);
})->with([
    'Monday' => ['2026-11-02 09:00:00', true],
    'Friday' => ['2026-10-30 09:00:00', true],
    'Saturday' => ['2026-10-31 09:00:00', false],
    'Sunday' => ['2026-11-01 09:00:00', false],
    // 22:30 on Sunday in UTC is 01:30 on Monday in Nairobi.
    'Monday morning in Nairobi, still Sunday in UTC' => ['2026-11-01 22:30:00', true],
    // 21:30 on Friday in UTC is 00:30 on Saturday in Nairobi.
    'Saturday in Nairobi, still Friday in UTC' => ['2026-10-30 21:30:00', false],
]);

it('leaves out the holidays listed, every year or once, and ignores entries it can’t read', function () {
    $days = workingDays('12-25, 2026-12-28,02-30, 2026-13-01, Christmas,,12-26');

    expect($days->isWorkingDay(utc('2026-12-25 09:00')))->toBeFalse()
        ->and($days->isWorkingDay(utc('2027-12-24 09:00')))->toBeTrue()
        ->and($days->isWorkingDay(utc('2026-12-28 09:00')))->toBeFalse()
        ->and($days->isWorkingDay(utc('2027-12-27 09:00')))->toBeTrue()
        // 30 February and month 13 aren't dates, so nothing is left out for them.
        ->and($days->isWorkingDay(utc('2027-03-02 09:00')))->toBeTrue()
        ->and($days->isWorkingDay(utc('2026-12-29 09:00')))->toBeTrue();
});

it('counts the working days since a moment, after its day up to today', function (string $from, string $to, int $count) {
    expect(workingDays('12-25,12-26')->between(utc($from), utc($to)))->toBe($count);
})->with([
    'the same day' => ['2026-11-02 06:00', '2026-11-02 15:00', 0],
    'Friday to Monday' => ['2026-10-30 06:00', '2026-11-02 06:00', 1],
    'Saturday to Monday' => ['2026-10-31 06:00', '2026-11-02 06:00', 1],
    'a working week' => ['2026-10-23 06:00', '2026-10-30 06:00', 5],
    'over Christmas' => ['2026-12-24 06:00', '2026-12-31 06:00', 4],
    'backwards' => ['2026-11-02 06:00', '2026-10-30 06:00', 0],
]);

it('finds where the last few working days began, today included if it is one', function (string $now, int $count, string $start) {
    expect(workingDays('12-25')->startOfWorkingDaysBack(utc($now), $count)->format('Y-m-d H:i e'))->toBe($start);
})->with([
    'five from a Monday' => ['2026-11-02 04:00', 5, '2026-10-27 00:00 Africa/Nairobi'],
    'one from a Monday' => ['2026-11-02 04:00', 1, '2026-11-02 00:00 Africa/Nairobi'],
    'five from a Saturday' => ['2026-10-31 09:00', 5, '2026-10-26 00:00 Africa/Nairobi'],
    'five over Christmas' => ['2026-12-29 09:00', 5, '2026-12-22 00:00 Africa/Nairobi'],
]);

it('stops counting after ten years, whatever the settings say', function () {
    $everyDay = implode(',', array_map(
        static fn (int $day): string => CarbonImmutable::create(2024, 1, 1)->addDays($day)->format('m-d'),
        range(0, 365),
    ));

    expect(workingDays($everyDay)->between(utc('2026-01-01'), utc('2046-01-01')))->toBe(0)
        ->and(workingDays($everyDay)->startOfWorkingDaysBack(utc('2026-01-01'), 5)->year)->toBeLessThan(2017);
});
