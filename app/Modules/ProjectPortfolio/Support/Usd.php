<?php

namespace App\Modules\ProjectPortfolio\Support;

use InvalidArgumentException;
use RoundingMode;

/**
 * US dollar amounts as the database gives them ("725000.00", "-2339893.00"),
 * added up and shown in whole cents, never as floating point.
 */
final class Usd
{
    /** The largest amount a decimal(15, 2) column holds, in cents. */
    public const int MAX_CENTS = 999_999_999_999_999;

    /** @throws InvalidArgumentException when it isn't an amount with at most two decimals */
    public static function cents(string $amount): int
    {
        if (preg_match('/^(-?)(\d{1,13})(?:\.(\d{1,2}))?$/', trim($amount), $match) !== 1) {
            throw new InvalidArgumentException("\"{$amount}\" is not an amount in dollars and cents.");
        }

        $cents = (int) $match[2] * 100 + (int) str_pad($match[3] ?? '0', 2, '0');

        return $match[1] === '-' ? -$cents : $cents;
    }

    /** "1234.50", as the database stores it. */
    public static function amount(int $cents): string
    {
        $whole = intdiv(abs($cents), 100);
        $fraction = str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);

        return ($cents < 0 ? '-' : '')."{$whole}.{$fraction}";
    }

    /** "USD 1,234.50", or "USD -2,339,893.00" for a reversal. */
    public static function format(int $cents): string
    {
        $whole = number_format(intdiv(abs($cents), 100));
        $fraction = str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);

        return 'USD '.($cents < 0 ? '-' : '')."{$whole}.{$fraction}";
    }

    /** An amount as the database gives it, shown as format() does; "" when there is none. */
    public static function show(mixed $amount): string
    {
        if (is_int($amount)) {
            return self::format($amount * 100);
        }

        return is_string($amount) && $amount !== '' ? self::format(self::cents($amount)) : '';
    }

    /**
     * A percentage of an amount, in cents, rounded half away from zero as
     * PostgreSQL's round() does: 7.6923% of USD 4,200,000.00 is
     * USD 323,076.60. Worked out exactly, never in floating point.
     *
     * @param  string  $percent  from 0 to 100, with at most four decimals, as GEF gives Kenya's share ("7.6923")
     *
     * @throws InvalidArgumentException when it isn't such a percentage
     */
    public static function percentOf(int $cents, string $percent): int
    {
        if (preg_match('/^(?:100(?:\.0{1,4})?|\d{1,2}(?:\.\d{1,4})?)$/', $percent) !== 1) {
            throw new InvalidArgumentException("\"{$percent}\" is not a percentage from 0 to 100.");
        }

        return (int) bcround(bcdiv(bcmul((string) $cents, $percent, 4), '100', 6), 0, RoundingMode::HalfAwayFromZero);
    }

    /**
     * What share one amount is of another, to one decimal place: "61.4%". Null
     * when there is nothing to compare with.
     */
    public static function share(int $part, ?int $whole): ?string
    {
        if ($whole === null || $whole <= 0) {
            return null;
        }

        // Only the percentage is rounded, so floating point is fine here.
        return number_format($part / $whole * 100, 1).'%';
    }
}
