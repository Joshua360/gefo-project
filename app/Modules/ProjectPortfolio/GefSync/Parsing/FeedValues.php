<?php

namespace App\Modules\ProjectPortfolio\GefSync\Parsing;

use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidActivity;
use App\Modules\ProjectPortfolio\Support\Quantity;
use InvalidArgumentException;

/**
 * Cleans the values in GEF's files: stray spaces and tabs, "NA" for missing
 * text, sector names wrapped in "+![cdata[...]]+", and amounts with trailing
 * spaces. Malformed values throw InvalidActivity rather than being guessed.
 */
final class FeedValues
{
    /** Text with its whitespace collapsed, or null when it is empty or "NA". */
    public static function text(?string $value): ?string
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $clean === '' || in_array(strtoupper($clean), ['NA', 'N/A'], true) ? null : $clean;
    }

    /** A sector name without GEF's "+![cdata[...]]+" wrapping. */
    public static function sectorName(?string $value): ?string
    {
        $text = self::text($value);

        if ($text !== null && preg_match('/^\+!\[cdata\[(.*)\]\]\+$/is', $text, $match) === 1) {
            return self::text($match[1]);
        }

        return $text;
    }

    /** A date as YYYY-MM-DD, or null when missing. */
    public static function date(?string $value, string $what): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:$|T)/', $value, $match) !== 1
            || ! checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            throw new InvalidActivity(sprintf('its %s "%s" is not a date', $what, $value));
        }

        return "{$match[1]}-{$match[2]}-{$match[3]}";
    }

    /** An amount in cents: "725000  " is 72500000. */
    public static function cents(?string $value, string $what): int
    {
        $value = trim((string) $value);

        if (preg_match('/^(\d{1,13})(?:\.(\d{1,2}))?$/', $value, $match) !== 1) {
            throw new InvalidActivity(sprintf('its %s "%s" is not an amount', $what, $value));
        }

        return (int) $match[1] * 100 + (int) str_pad($match[2] ?? '0', 2, '0');
    }

    /** An amount that may be negative, in cents: a reversed disbursement is "-2339893  ". */
    public static function signedCents(?string $value, string $what): int
    {
        $value = trim((string) $value);

        if (! str_starts_with($value, '-')) {
            return self::cents($value, $what);
        }

        if (preg_match('/^-\d/', $value) !== 1) {
            throw new InvalidActivity(sprintf('its %s "%s" is not an amount', $what, $value));
        }

        return -self::cents(substr($value, 1), $what);
    }

    /** Cents as a decimal amount: 72500000 is "725000.00", and -150 is "-1.50". */
    public static function amount(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * A result's target or actual with four decimals, "1600" is "1600.0000",
     * or null when missing: unknown is not zero.
     */
    public static function quantity(?string $value, string $what): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        try {
            return Quantity::normal($value);
        } catch (InvalidArgumentException) {
            throw new InvalidActivity(sprintf('its %s "%s" is not a number', $what, $value));
        }
    }

    /** A percentage with four decimals, or null when missing. */
    public static function percent(?string $value, string $what): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{1,3}(?:\.\d+)?$/', $value) !== 1 || (float) $value > 100) {
            throw new InvalidActivity(sprintf('its %s "%s" is not a percentage', $what, $value));
        }

        return number_format((float) $value, 4, '.', '');
    }

    /**
     * A GML point, "latitude longitude", as two decimals with six places, or
     * null when missing.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function point(?string $value): ?array
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/^(-?\d{1,3}(?:\.\d+)?)\s+(-?\d{1,3}(?:\.\d+)?)$/', $value, $match) !== 1
            || abs((float) $match[1]) > 90 || abs((float) $match[2]) > 180) {
            throw new InvalidActivity(sprintf('a location\'s point "%s" is not a latitude and longitude', $value));
        }

        return [number_format((float) $match[1], 6, '.', ''), number_format((float) $match[2], 6, '.', '')];
    }

    /** A file's generated-datetime as "YYYY-MM-DD HH:MM:SS", or null when it is missing or malformed. */
    public static function generatedAt(?string $value): ?string
    {
        $date = self::generatedOn($value);

        if ($date === null || preg_match('/^\d{4}-\d{2}-\d{2}T(\d{2}):(\d{2}):(\d{2})/', (string) $value, $time) !== 1
            || (int) $time[1] > 23 || (int) $time[2] > 59 || (int) $time[3] > 59) {
            return null;
        }

        return "{$date} {$time[1]}:{$time[2]}:{$time[3]}";
    }

    /** The date part of a file's generated-datetime, or null when it is missing or malformed. */
    public static function generatedOn(?string $value): ?string
    {
        try {
            return self::date($value, 'generated date');
        } catch (InvalidActivity) {
            return null;
        }
    }
}
