<?php

use App\Modules\MonitoringEvaluation\Progress\ReportingPeriod;

it('names a progress update’s period in words', function (string $start, string $end, string $words) {
    expect(ReportingPeriod::describe($start, $end))->toBe($words);
})->with([
    'half a year' => ['2026-01-01', '2026-06-30', 'January to June 2026'],
    'one month' => ['2026-06-01', '2026-06-30', 'June 2026'],
    'February in a common year' => ['2026-02-01', '2026-02-28', 'February 2026'],
    'a GEF fiscal year' => ['2025-07-01', '2026-06-30', 'July 2025 to June 2026'],
    'days in one year' => ['2026-02-03', '2026-06-15', '3 February to 15 June 2026'],
    'days across two years' => ['2025-12-15', '2026-01-10', '15 December 2025 to 10 January 2026'],
    'one day' => ['2026-06-15', '2026-06-15', '15 June 2026'],
    'to the end of a month, not from its start' => ['2026-01-02', '2026-06-30', '2 January to 30 June 2026'],
]);
