<?php

namespace App\Modules\ProjectPortfolio\GefSync\Sync;

use App\Modules\ProjectPortfolio\Enums\FundingSource;
use App\Modules\ProjectPortfolio\Enums\GefProjectType;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/**
 * SyncedFields' names and values in words, the same in the review queue and
 * in the audit log.
 */
final class SyncedFieldText
{
    private const array LABELS = [
        'iati_identifier' => 'IATI identifier',
        'gef_title' => 'Title',
        'gef_description' => 'Description',
        'gef_stage' => 'Status',
        'gef_approval_date' => 'Approval date',
        'gef_start_date' => 'Start date',
        'gef_end_date' => 'End date',
        'gef_grant_usd' => 'GEF grant',
        'gef_kenya_share_percent' => 'Kenya’s share',
        'gef_sectors' => 'Sectors',
        'gef_executing_partners' => 'Executing partners',
        'gef_scope' => 'Scope',
        'gef_countries' => 'Countries',
        'gef_project_type' => 'Project type',
        'gef_funding_source' => 'Funding source',
        'gef_co_financing_usd' => 'Co-financing',
        SyncedFields::CYCLE => 'Cycle',
        SyncedFields::FOCAL_AREAS => 'Focal areas',
        SyncedFields::IMPLEMENTING_AGENCIES => 'Implementing agencies',
        SyncedFields::LOCATIONS => 'Locations',
        GefDisbursementWriter::FIELD => 'GEF’s disbursements',
        GefResultWriter::FIELD => 'GEF’s results',
    ];

    public static function label(?string $field): string
    {
        return self::LABELS[$field] ?? (string) $field;
    }

    /** A value as SyncedFields holds it, such as "USD 725,000.00" or "Vihiga, Migori". */
    public static function value(?string $field, mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return 'empty';
        }

        if ($field === GefDisbursementWriter::FIELD && is_array($value)) {
            return GefDisbursementWriter::describe($value);
        }

        if ($field === GefResultWriter::FIELD && is_array($value)) {
            return GefResultWriter::describe($value);
        }

        if (is_array($value)) {
            return implode(', ', array_map(
                static fn (mixed $item): string => is_array($item) ? (string) ($item[0] ?? '') : self::scalar($item),
                $value,
            ));
        }

        $text = self::scalar($value);

        return match ($field) {
            'gef_stage' => ProjectStage::tryFrom($text)?->label() ?? $text,
            'gef_scope' => ProjectScope::tryFrom($text)?->label() ?? $text,
            'gef_project_type' => GefProjectType::tryFrom($text)?->label() ?? $text,
            'gef_funding_source' => FundingSource::tryFrom($text)?->label() ?? $text,
            'gef_grant_usd', 'gef_co_financing_usd' => 'USD '.number_format((float) $text, 2),
            'gef_kenya_share_percent' => rtrim(rtrim(number_format((float) $text, 4), '0'), '.').'%',
            'gef_approval_date', 'gef_start_date', 'gef_end_date' => self::date($text),
            default => $text,
        };
    }

    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function date(string $date): string
    {
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $date)?->format('j M Y') ?? $date;
        } catch (InvalidFormatException) {
            return $date;
        }
    }
}
