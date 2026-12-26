<?php

namespace App\Modules\AnalyticsIntelligence\UpdateRequests;

use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\MonitoringEvaluation\Tracking\TrackingRefused;
use Carbon\CarbonImmutable;
use UnexpectedValueException;

/**
 * What a request for an update and its answer may say (step 10d), checked
 * the same way whichever screen sends them. Dates are in Nairobi.
 */
final class UpdateRequestInput
{
    /** The longest message or answer, as the database allows. */
    public const int MAX_TEXT_LENGTH = 2000;

    /** A request is due this many days after it is sent unless the approver changes it (S10). */
    public const int DEFAULT_DUE_DAYS = 14;

    /** The latest due date an approver may give, in days from today. */
    public const int MAX_DUE_DAYS = 365;

    /** @throws UpdateRequestRefused */
    public static function text(?string $text, string $what): string
    {
        $text = trim((string) $text);

        if ($text === '') {
            throw new UpdateRequestRefused("Give the {$what}. Nothing was changed.");
        }

        if (mb_strlen($text) > self::MAX_TEXT_LENGTH) {
            throw new UpdateRequestRefused("The {$what} is longer than ".self::MAX_TEXT_LENGTH.' characters. Nothing was changed.');
        }

        return $text;
    }

    /**
     * A due date after today and at most a year ahead: "2027-01-09".
     *
     * @param  string  $today  the date in Nairobi
     *
     * @throws UpdateRequestRefused
     */
    public static function dueOn(mixed $value, string $today): string
    {
        try {
            $dueOn = TrackingInput::date($value, 'due date');
        } catch (TrackingRefused $refusal) {
            throw new UpdateRequestRefused($refusal->getMessage());
        }

        if ($dueOn <= $today || $dueOn > self::latestDueOn($today)) {
            throw new UpdateRequestRefused('The due date must be after today and no later than '.TrackingInput::show(self::latestDueOn($today)).'. Nothing was changed.');
        }

        return $dueOn;
    }

    /** @param  string  $today  the date in Nairobi */
    public static function defaultDueOn(string $today): string
    {
        return self::day($today)->addDays(self::DEFAULT_DUE_DAYS)->toDateString();
    }

    /** @param  string  $today  the date in Nairobi */
    public static function earliestDueOn(string $today): string
    {
        return self::day($today)->addDay()->toDateString();
    }

    /** @param  string  $today  the date in Nairobi */
    public static function latestDueOn(string $today): string
    {
        return self::day($today)->addDays(self::MAX_DUE_DAYS)->toDateString();
    }

    private static function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC') ?: throw new UnexpectedValueException("\"{$date}\" is not a date.");
    }
}
