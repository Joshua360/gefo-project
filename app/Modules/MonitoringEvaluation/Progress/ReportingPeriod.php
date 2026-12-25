<?php

namespace App\Modules\MonitoringEvaluation\Progress;

use Carbon\CarbonImmutable;

/**
 * A progress update's period in words, for the public page and the staff
 * screens: "January to June 2026" when it runs over whole months, otherwise
 * "3 February to 15 June 2026".
 */
final class ReportingPeriod
{
    /** @param  string  $start  and $end as the database keeps them, "2026-06-30" */
    public static function describe(string $start, string $end): string
    {
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $start);
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $end);

        if ($from === null || $to === null) {
            return "{$start} to {$end}";
        }

        $sameYear = $from->year === $to->year;

        if ($from->day === 1 && $to->isLastOfMonth()) {
            return match (true) {
                $sameYear && $from->month === $to->month => $to->format('F Y'),
                $sameYear => $from->format('F').' to '.$to->format('F Y'),
                default => $from->format('F Y').' to '.$to->format('F Y'),
            };
        }

        return match (true) {
            $from->equalTo($to) => $to->format('j F Y'),
            $sameYear => $from->format('j F').' to '.$to->format('j F Y'),
            default => $from->format('j F Y').' to '.$to->format('j F Y'),
        };
    }
}
