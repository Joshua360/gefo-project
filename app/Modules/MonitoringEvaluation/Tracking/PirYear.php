<?php

namespace App\Modules\MonitoringEvaluation\Tracking;

/**
 * A Project Implementation Report covers a GEF fiscal year, 1 July to
 * 30 June. PIR year 2026 is the year that ended on 30 June 2026.
 */
final class PirYear
{
    /** The GEF's first full year of projects. */
    public const int FIRST = 1992;

    public static function label(int $year): string
    {
        return "PIR {$year} (July ".($year - 1)." to June {$year})";
    }

    /** The latest PIR year that has ended by a date: on 24 Dec 2026, 2026. */
    public static function latestEnded(string $today): int
    {
        $year = (int) substr($today, 0, 4);

        return (int) substr($today, 5, 2) >= 7 ? $year : $year - 1;
    }

    public static function canBeRated(int $year, string $today): bool
    {
        return $year >= self::FIRST && $year <= self::latestEnded($today);
    }

    /**
     * The years staff may rate, newest first, without the ones already rated.
     *
     * @param  list<int>  $taken
     * @return array<int, string> labels by year
     */
    public static function choices(string $today, array $taken, ?int $from = null): array
    {
        $choices = [];

        for ($year = self::latestEnded($today); $year >= max(self::FIRST, $from ?? self::FIRST); $year--) {
            if (! in_array($year, $taken, true)) {
                $choices[$year] = self::label($year);
            }
        }

        return $choices;
    }
}
