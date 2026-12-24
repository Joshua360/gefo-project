<?php

use App\Modules\MonitoringEvaluation\Tracking\PirYear;

it('names a PIR year by the GEF fiscal year it covers', function () {
    expect(PirYear::label(2026))->toBe('PIR 2026 (July 2025 to June 2026)');
});

it('knows which PIR years have ended', function (string $today, int $latest) {
    expect(PirYear::latestEnded($today))->toBe($latest)
        ->and(PirYear::canBeRated($latest, $today))->toBeTrue()
        ->and(PirYear::canBeRated($latest + 1, $today))->toBeFalse();
})->with([
    'in December' => ['2026-12-24', 2026],
    'on 30 June, the last day of the year' => ['2026-06-30', 2025],
    'on 1 July, the day after it ends' => ['2026-07-01', 2026],
    'in January' => ['2027-01-15', 2026],
]);

it('offers the years that have ended and have no ratings yet, newest first', function () {
    expect(PirYear::choices('2026-12-24', [2025], 2022))->toBe([
        2026 => 'PIR 2026 (July 2025 to June 2026)',
        2024 => 'PIR 2024 (July 2023 to June 2024)',
        2023 => 'PIR 2023 (July 2022 to June 2023)',
        2022 => 'PIR 2022 (July 2021 to June 2022)',
    ])
        ->and(array_key_last(PirYear::choices('2026-12-24', [])))->toBe(PirYear::FIRST)
        ->and(PirYear::canBeRated(PirYear::FIRST - 1, '2026-12-24'))->toBeFalse();
});
