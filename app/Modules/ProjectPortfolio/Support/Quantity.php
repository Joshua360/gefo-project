<?php

namespace App\Modules\ProjectPortfolio\Support;

use InvalidArgumentException;

/**
 * The numbers results are measured in (hectares, people, tonnes of CO₂e), as
 * the database stores them: decimal(24, 4), such as "19000.0000". They stay
 * text, so nothing is lost to floating point; only a percentage is rounded.
 */
final class Quantity
{
    public const int MAX_WHOLE_DIGITS = 20;

    public const int MAX_DECIMALS = 4;

    /**
     * A number as the database stores it: "1600" is "1600.0000".
     *
     * @throws InvalidArgumentException when it isn't a plain number with at most four decimals
     */
    public static function normal(string $number): string
    {
        $pattern = '/^(-?)(\d{1,'.self::MAX_WHOLE_DIGITS.'})(?:\.(\d{1,'.self::MAX_DECIMALS.'}))?$/';

        if (preg_match($pattern, trim($number), $match) !== 1) {
            throw new InvalidArgumentException("\"{$number}\" is not a number with at most ".self::MAX_DECIMALS.' decimals.');
        }

        $whole = ltrim($match[2], '0') ?: '0';
        $fraction = str_pad($match[3] ?? '', self::MAX_DECIMALS, '0');
        $zero = $whole === '0' && trim($fraction, '0') === '';

        return ($match[1] === '-' && ! $zero ? '-' : '')."{$whole}.{$fraction}";
    }

    /** A number as staff read it: "19000.0000" is "19,000" and "12.5000" is "12.5"; "" when there is none. */
    public static function show(mixed $number): string
    {
        if (is_int($number)) {
            $number = (string) $number;
        }

        if (! is_string($number) || preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $number, $match) !== 1) {
            return '';
        }

        $whole = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', ltrim($match[2], '0') ?: '0');
        $fraction = rtrim($match[3] ?? '', '0');

        return $match[1].$whole.($fraction === '' ? '' : ".{$fraction}");
    }

    /** A number with its unit: "19,000 Hectares". */
    public static function withUnit(mixed $number, ?string $unit): string
    {
        $shown = self::show($number);

        return $shown === '' || $unit === null || $unit === '' ? $shown : "{$shown} {$unit}";
    }

    /**
     * How far the actual has come from the baseline to the target, to one
     * decimal place: "62.5%". With no baseline it counts from zero, so it
     * works for indicators that should fall as well as rise. Null when the
     * target or the actual is unknown, or the target is the baseline.
     */
    public static function progress(?string $baseline, ?string $target, ?string $actual): ?string
    {
        if ($target === null || $actual === null) {
            return null;
        }

        $from = $baseline === null ? 0.0 : (float) $baseline;
        $distance = (float) $target - $from;

        if ($distance === 0.0) {
            return null;
        }

        return number_format(((float) $actual - $from) / $distance * 100, 1).'%';
    }
}
