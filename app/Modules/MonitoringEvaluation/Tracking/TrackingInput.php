<?php

namespace App\Modules\MonitoringEvaluation\Tracking;

use App\Modules\ProjectPortfolio\Support\Quantity;
use App\Modules\ProjectPortfolio\Support\Usd;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Checks and cleans what staff type into the tracking forms. The forms check
 * the same things first; this is the rule that holds whatever calls the
 * services. Refusals say what to fix and that nothing was changed.
 */
final class TrackingInput
{
    public const int MAX_TITLE_LENGTH = 200;

    public const int MAX_NOTE_LENGTH = 1000;

    public const int MAX_INDICATOR_NAME_LENGTH = 300;

    public const int MAX_UNIT_LENGTH = 100;

    /** The GEF's pilot phase began in 1991: no project date is earlier. */
    public const string EARLIEST_DATE = '1991-01-01';

    public const string LATEST_DATE = '2100-12-31';

    /** @throws TrackingRefused */
    public static function title(string $title): string
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', $title));

        if ($title === '') {
            throw new TrackingRefused('Give the milestone a name. Nothing was changed.');
        }

        if (mb_strlen($title) > self::MAX_TITLE_LENGTH) {
            throw new TrackingRefused('The name is longer than '.self::MAX_TITLE_LENGTH.' characters. Nothing was changed.');
        }

        return $title;
    }

    /**
     * A line of text that must be given, such as an indicator's name, with its
     * spaces tidied.
     *
     * @throws TrackingRefused
     */
    public static function line(?string $value, string $what, int $maxLength): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        if ($value === '') {
            throw new TrackingRefused("Give the {$what}. Nothing was changed.");
        }

        if (mb_strlen($value) > $maxLength) {
            throw new TrackingRefused("The {$what} is longer than {$maxLength} characters. Nothing was changed.");
        }

        return $value;
    }

    /**
     * A number such as "19,000" or "12.5", returned as the database stores it,
     * "19000.0000"; null when empty and not required. Unknown stays null,
     * never zero.
     *
     * @throws TrackingRefused
     */
    public static function quantity(?string $value, string $what, bool $required): ?string
    {
        $value = str_replace([',', ' '], '', trim((string) $value));

        if ($value === '') {
            if ($required) {
                throw new TrackingRefused("Give the {$what}. Nothing was changed.");
            }

            return null;
        }

        try {
            return Quantity::normal($value);
        } catch (InvalidArgumentException) {
            throw new TrackingRefused("Give the {$what} as a number, such as 1600 or 12.5, with at most ".Quantity::MAX_DECIMALS.' decimals. Nothing was changed.');
        }
    }

    /**
     * A date such as "2026-09-30", as the forms send it.
     *
     * @throws TrackingRefused
     */
    public static function date(mixed $value, string $what): string
    {
        $value = is_string($value) ? trim($value) : '';

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match) !== 1
            || ! checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            throw new TrackingRefused("Give the {$what} as a date. Nothing was changed.");
        }

        if ($value < self::EARLIEST_DATE || $value > self::LATEST_DATE) {
            throw new TrackingRefused("The {$what} must be between ".self::show(self::EARLIEST_DATE).' and '.self::show(self::LATEST_DATE).'. Nothing was changed.');
        }

        return $value;
    }

    /**
     * A date that may be left out: null when empty.
     *
     * @throws TrackingRefused
     */
    public static function optionalDate(mixed $value, string $what): ?string
    {
        return $value === null || (is_string($value) && trim($value) === '') ? null : self::date($value, $what);
    }

    /**
     * A date that has come: today or earlier, in Nairobi.
     *
     * @throws TrackingRefused
     */
    public static function pastDate(mixed $value, string $what): string
    {
        $date = self::date($value, $what);

        if ($date > self::today()) {
            throw new TrackingRefused("The {$what} can’t be in the future. Nothing was changed.");
        }

        return $date;
    }

    /**
     * An amount in US dollars, such as "1,250,000.50": returned as the
     * database stores it, "1250000.50".
     *
     * @throws TrackingRefused
     */
    public static function amount(string $value): string
    {
        $value = str_replace([',', ' '], '', trim($value));

        if (preg_match('/^\d{1,13}(\.\d{1,2})?$/', $value) !== 1) {
            throw new TrackingRefused('Give the amount in US dollars, such as 1250000 or 1250000.50. Nothing was changed.');
        }

        return Usd::amount(Usd::cents($value));
    }

    /**
     * A note or reason, null when empty and not required.
     *
     * @throws TrackingRefused
     */
    public static function note(?string $note, bool $required, string $what = 'reason'): ?string
    {
        $note = trim((string) $note);

        if ($note === '') {
            if ($required) {
                throw new TrackingRefused("Give the {$what}. Nothing was changed.");
            }

            return null;
        }

        if (mb_strlen($note) > self::MAX_NOTE_LENGTH) {
            throw new TrackingRefused("The {$what} is longer than ".self::MAX_NOTE_LENGTH.' characters. Nothing was changed.');
        }

        return $note;
    }

    /** Today's date in Nairobi, where the OFP works: "2026-12-24". */
    public static function today(): string
    {
        return CarbonImmutable::now(self::timezone())->toDateString();
    }

    /** A date as staff read it: "30 Sep 2026". */
    public static function show(?string $date): string
    {
        if ($date === null) {
            return '';
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $date)?->format('j M Y') ?? $date;
    }

    private static function timezone(): string
    {
        $timezone = config('gef_staff.display_timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : 'Africa/Nairobi';
    }
}
