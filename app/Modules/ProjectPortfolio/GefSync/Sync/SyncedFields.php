<?php

namespace App\Modules\ProjectPortfolio\GefSync\Sync;

use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\GefSync\Parsing\FeedLocation;
use App\Modules\ProjectPortfolio\GefSync\Parsing\GefActivity;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Models\ProjectLocation;

/**
 * The project fields the sync compares and may change, as plain values that
 * compare with === and store as JSON in the change log. Columns not listed,
 * such as co-financing and focal areas, are not in GEF's feed and stay as
 * staff set them.
 */
final class SyncedFields
{
    /** Project columns that hold GEF's values. */
    public const array COLUMNS = [
        'iati_identifier', 'gef_title', 'gef_description', 'gef_stage',
        'gef_approval_date', 'gef_start_date', 'gef_end_date', 'gef_grant_usd',
        'gef_kenya_share_percent', 'gef_sectors', 'gef_executing_partners',
    ];

    /** The cycle's code, while the cycle is derived from the approval date. */
    public const string CYCLE = 'cycle';

    /** The codes of the implementing agencies the portal knows. */
    public const string IMPLEMENTING_AGENCIES = 'implementing_agencies';

    /** GEF's locations, as [name, latitude, longitude]. */
    public const string LOCATIONS = 'locations';

    /**
     * Fields staff can't keep their own value of (DC2): the identifier names
     * GEF's record, and a clerk confirms the cycle on the new project instead.
     */
    private const array GEF_ONLY = ['iati_identifier', self::CYCLE];

    public static function isField(string $field): bool
    {
        return in_array($field, [...self::COLUMNS, self::CYCLE, self::IMPLEMENTING_AGENCIES, self::LOCATIONS], true);
    }

    /** Whether staff may answer GEF's value of the field with "keep ours". */
    public static function canKeepOurs(string $field): bool
    {
        return self::isField($field) && ! in_array($field, self::GEF_ONLY, true);
    }

    /**
     * @param  list<string>  $agencyCodes
     * @return array<string, mixed>
     */
    public static function fromActivity(GefActivity $activity, ?string $cycleCode, array $agencyCodes): array
    {
        sort($agencyCodes);

        return [
            'iati_identifier' => $activity->iatiIdentifier,
            'gef_title' => $activity->title,
            'gef_description' => $activity->description,
            'gef_stage' => $activity->stage->value,
            'gef_approval_date' => $activity->approvalDate,
            'gef_start_date' => $activity->startDate,
            'gef_end_date' => $activity->endDate,
            'gef_grant_usd' => $activity->grantUsd,
            'gef_kenya_share_percent' => $activity->kenyaSharePercent,
            'gef_sectors' => $activity->sectors,
            'gef_executing_partners' => $activity->executingPartners,
            self::CYCLE => $cycleCode,
            self::IMPLEMENTING_AGENCIES => array_values(array_unique($agencyCodes)),
            self::LOCATIONS => array_map(
                static fn (FeedLocation $location): array => [$location->name, $location->latitude, $location->longitude],
                $activity->locations,
            ),
        ];
    }

    /**
     * What the project shows, field by field. Needs the project's cycle,
     * implementing agencies and locations.
     *
     * @return array<string, mixed>
     */
    public static function fromProject(Project $project): array
    {
        $agencyCodes = $project->implementingAgencies
            ->map(static fn (Agency $agency): string => $agency->code)
            ->sort()
            ->values()
            ->all();

        $locations = $project->locations
            ->filter(static fn (ProjectLocation $location): bool => $location->source === ProjectSource::Iati)
            ->sortBy('id')
            ->map(static fn (ProjectLocation $location): array => [$location->name, $location->latitude, $location->longitude])
            ->values()
            ->all();

        return [
            'iati_identifier' => $project->iati_identifier,
            'gef_title' => $project->gef_title,
            'gef_description' => $project->gef_description,
            'gef_stage' => $project->gef_stage->value,
            'gef_approval_date' => $project->gef_approval_date?->toDateString(),
            'gef_start_date' => $project->gef_start_date?->toDateString(),
            'gef_end_date' => $project->gef_end_date?->toDateString(),
            'gef_grant_usd' => $project->gef_grant_usd,
            'gef_kenya_share_percent' => $project->gef_kenya_share_percent,
            'gef_sectors' => array_values($project->gef_sectors ?? []),
            'gef_executing_partners' => array_values($project->gef_executing_partners ?? []),
            self::CYCLE => $project->cycle?->code,
            self::IMPLEMENTING_AGENCIES => $agencyCodes,
            self::LOCATIONS => $locations,
        ];
    }

    /**
     * What GEF published last, field by field, as the sync compares it: what
     * the project shows, except where staff corrected a field, whose GEF value
     * is kept with the correction. Needs the project's overrides as well.
     *
     * @return array<string, mixed>
     */
    public static function gefValues(Project $project): array
    {
        $values = self::fromProject($project);

        foreach ($project->overrides as $override) {
            if (array_key_exists($override->field, $values)) {
                $values[$override->field] = $override->gef_value;
            }
        }

        return $values;
    }

    /** Whether two values are the same, ignoring the key order JSON storage may change. */
    public static function same(mixed $a, mixed $b): bool
    {
        return self::canonical($a) === self::canonical($b);
    }

    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::canonical(...), $value);
    }
}
