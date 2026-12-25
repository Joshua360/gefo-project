<?php

namespace App\Modules\ProjectPortfolio\Corrections;

use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFields;
use App\Modules\ProjectPortfolio\Models\Agency;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/**
 * The GEF fields staff may correct (DC3) and enter for a project added by
 * hand (DC4): those the public pages show, except the IATI identifier and
 * the cycle, which always come from GEF (D15, D19). Each value is checked and
 * put the way SyncedFields holds it, so it compares with GEF's and the sync
 * reads it as any other value.
 */
final class CorrectableFields
{
    /** Each field, with the name PublicProjectData gives it, in that class's order. */
    public const array PUBLIC_NAMES = [
        'gef_title' => 'title',
        'gef_description' => 'description',
        SyncedFields::IMPLEMENTING_AGENCIES => 'implementingAgencies',
        'gef_stage' => 'approvalStage',
        'gef_grant_usd' => 'gefGrantUsd',
        'gef_start_date' => 'startDate',
        'gef_end_date' => 'endDate',
    ];

    public const int MAX_TITLE_LENGTH = 500;

    public const int MAX_DESCRIPTION_LENGTH = 20000;

    public const int MAX_AGENCIES = 10;

    /** Up to USD 9,999,999,999,999.99, as the column holds. */
    private const string AMOUNT = '/^(\d{1,13})(?:\.(\d{1,2}))?$/';

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::PUBLIC_NAMES);
    }

    public static function isCorrectable(string $field): bool
    {
        return array_key_exists($field, self::PUBLIC_NAMES);
    }

    /**
     * The value checked and in SyncedFields' form: text trimmed, dates as
     * Y-m-d, the grant with two decimals, agencies as their sorted codes.
     *
     * @throws InvalidValue with what is wrong, for the person who entered it
     */
    public static function normalise(string $field, mixed $value): mixed
    {
        return match ($field) {
            'gef_title' => self::title($value),
            'gef_description' => self::description($value),
            'gef_stage' => self::stage($value),
            'gef_grant_usd' => self::amount($value),
            'gef_start_date', 'gef_end_date' => self::date($field, $value),
            SyncedFields::IMPLEMENTING_AGENCIES => self::agencies($value),
            default => throw new InvalidValue("{$field} isn’t a field staff can correct."),
        };
    }

    /**
     * @throws InvalidValue when the project would end before it starts
     */
    public static function checkDates(?string $start, ?string $end): void
    {
        if ($start !== null && $end !== null && $end < $start) {
            throw new InvalidValue('The end date is before the start date.');
        }
    }

    private static function title(mixed $value): string
    {
        $title = is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';

        if ($title === '') {
            throw new InvalidValue('Give the title.');
        }

        if (mb_strlen($title) > self::MAX_TITLE_LENGTH) {
            throw new InvalidValue('The title is longer than '.self::MAX_TITLE_LENGTH.' characters.');
        }

        return $title;
    }

    private static function description(mixed $value): ?string
    {
        $text = is_string($value) ? trim(str_replace(["\r\n", "\r"], "\n", $value)) : '';

        if (mb_strlen($text) > self::MAX_DESCRIPTION_LENGTH) {
            throw new InvalidValue('The description is longer than '.self::MAX_DESCRIPTION_LENGTH.' characters.');
        }

        return $text === '' ? null : $text;
    }

    private static function stage(mixed $value): string
    {
        $stage = is_string($value) ? ProjectStage::tryFrom($value) : null;

        if ($stage === null) {
            throw new InvalidValue('Choose one of the statuses listed.');
        }

        return $stage->value;
    }

    /** "1,250,000" or "1250000.5" becomes "1250000.00" and "1250000.50"; empty is no amount. */
    private static function amount(mixed $value): ?string
    {
        $text = is_string($value) || is_int($value) ? str_replace([',', ' '], '', trim((string) $value)) : '';

        if ($text === '') {
            return null;
        }

        if (preg_match(self::AMOUNT, $text, $parts) !== 1) {
            throw new InvalidValue('Give the GEF grant in US dollars, such as 1250000 or 1250000.50.');
        }

        $whole = ltrim($parts[1], '0');

        return ($whole === '' ? '0' : $whole).'.'.str_pad($parts[2] ?? '', 2, '0');
    }

    private static function date(string $field, mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        if ($text === '') {
            return null;
        }

        $name = $field === 'gef_start_date' ? 'start date' : 'end date';

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $text);
        } catch (InvalidFormatException) {
            $date = null;
        }

        if ($date === null || $date->format('Y-m-d') !== $text || $date->year < 1990 || $date->year > 2100) {
            throw new InvalidValue("The {$name} isn’t a date between 1990 and 2100.");
        }

        return $text;
    }

    /** @return list<string> */
    private static function agencies(mixed $value): array
    {
        $codes = array_values(array_unique(array_filter(is_array($value) ? $value : [], is_string(...))));

        if ($codes === []) {
            throw new InvalidValue('Choose at least one implementing agency.');
        }

        if (count($codes) > self::MAX_AGENCIES) {
            throw new InvalidValue('Choose up to '.self::MAX_AGENCIES.' implementing agencies.');
        }

        $known = Agency::query()->where('is_gef_agency', true)->whereIn('code', $codes)->pluck('code')->all();

        if (count($known) !== count($codes)) {
            throw new InvalidValue('Choose the implementing agencies from the list of GEF agencies.');
        }

        sort($codes);

        return $codes;
    }
}
