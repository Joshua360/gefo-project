<?php

namespace App\Modules\ProjectPortfolio\GefSync\Sync;

use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\GefSync\Parsing\FeedLocation;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Models\ProjectLocation;
use InvalidArgumentException;

/**
 * The project fields the sync compares and may change, as plain values that
 * compare with === and store as JSON in the change log. They come from GEF's
 * IATI files and its project database export (D21), and only the fields a
 * project's sources give are compared: a project only GEF's database lists
 * keeps no description, dates or places.
 *
 * Focal areas and the cycle staff set too, so where GEF's database gives
 * them, GEF's values are kept apart (gef_database_focal_areas and
 * gef_database_cycle_id) and ProjectReconciler compares those instead.
 */
final class SyncedFields
{
    /** Project columns that hold GEF's values. */
    public const array COLUMNS = [
        'iati_identifier', 'gef_title', 'gef_description', 'gef_stage',
        'gef_approval_date', 'gef_start_date', 'gef_end_date', 'gef_grant_usd',
        'gef_kenya_share_percent', 'gef_sectors', 'gef_executing_partners',
        'gef_scope', 'gef_countries', 'gef_project_type', 'gef_funding_source',
        'gef_co_financing_usd',
    ];

    /** The cycle's code: GEF's database's, or else derived from IATI's approval date. */
    public const string CYCLE = 'cycle';

    /** The focal areas' names, as FocalArea gives them. */
    public const string FOCAL_AREAS = 'gef_focal_areas';

    /** The codes of the implementing agencies the portal knows. */
    public const string IMPLEMENTING_AGENCIES = 'implementing_agencies';

    /** GEF's locations, as [name, latitude, longitude]. */
    public const string LOCATIONS = 'locations';

    /**
     * Fields both of GEF's sources give, where IATI's files win (G6). GEF's
     * database gives them only for projects IATI has never listed.
     */
    public const array IATI_FIRST = ['gef_title', 'gef_stage', 'gef_grant_usd', self::IMPLEMENTING_AGENCIES];

    /** The identifier names GEF's record, so staff can't keep their own value of it (DC2). */
    private const array GEF_ONLY = ['iati_identifier'];

    /** Fields whose GEF value, from GEF's database, is kept in a column of its own. */
    private const array KEPT_APART = [self::CYCLE, self::FOCAL_AREAS];

    public static function isField(string $field): bool
    {
        return in_array($field, [...self::COLUMNS, self::CYCLE, self::FOCAL_AREAS, self::IMPLEMENTING_AGENCIES, self::LOCATIONS], true);
    }

    /** Whether staff may answer GEF's value of the field with "keep ours". */
    public static function canKeepOurs(string $field): bool
    {
        return self::isField($field) && ! in_array($field, self::GEF_ONLY, true);
    }

    /**
     * Whether GEF's value of the field is kept apart from the portal's, so
     * keeping ours needs no correction: the sync already knows GEF's value
     * and asks again only when GEF changes it.
     */
    public static function isKeptApart(string $field): bool
    {
        return in_array($field, self::KEPT_APART, true);
    }

    /**
     * The fields GEF's sources give, in the order the change log lists them:
     * IATI's, if GEF publishes the project there, then what only GEF's
     * database gives. The status is left out while GEF hasn't approved the
     * concept (G2). The cycle is the one derived from IATI's approval date;
     * where GEF's database gives a cycle the portal knows, ProjectReconciler
     * compares that instead.
     *
     * @param  list<string>  $agencyCodes  the implementing agencies the portal knows, by code
     * @return array<string, mixed>
     */
    public static function fromSources(GefSources $sources, ?string $derivedCycleCode, array $agencyCodes): array
    {
        $activity = $sources->activity;
        $database = $sources->database;
        $stage = $sources->stage();
        sort($agencyCodes);

        return [
            ...($activity === null ? [] : ['iati_identifier' => $activity->iatiIdentifier]),
            'gef_title' => $sources->title(),
            ...($activity === null ? [] : ['gef_description' => $activity->description]),
            ...($stage === null ? [] : ['gef_stage' => $stage->value]),
            ...($activity === null ? [] : [
                'gef_approval_date' => $activity->approvalDate,
                'gef_start_date' => $activity->startDate,
                'gef_end_date' => $activity->endDate,
            ]),
            'gef_grant_usd' => $sources->grantUsd(),
            ...($activity === null ? [] : [
                'gef_kenya_share_percent' => $activity->kenyaSharePercent,
                'gef_sectors' => $activity->sectors,
                'gef_executing_partners' => $activity->executingPartners,
            ]),
            ...($activity === null ? [] : [self::CYCLE => $derivedCycleCode]),
            self::IMPLEMENTING_AGENCIES => array_values(array_unique($agencyCodes)),
            ...($activity === null ? [] : [self::LOCATIONS => array_map(
                static fn (FeedLocation $location): array => [$location->name, $location->latitude, $location->longitude],
                $activity->locations,
            )]),
            ...($database === null ? [] : [
                'gef_scope' => $database->scope->value,
                'gef_countries' => $database->countries,
                'gef_project_type' => $database->type->value,
                'gef_funding_source' => $database->fundingSource?->value,
                'gef_co_financing_usd' => $database->coFinancingUsd,
            ]),
        ];
    }

    /**
     * GEF's database's value of a field kept apart: its focal areas, or its
     * cycle's code. Null when it gives none.
     */
    public static function gefDatabaseValue(Project $project, string $field): mixed
    {
        return match ($field) {
            self::FOCAL_AREAS => $project->gef_database_focal_areas,
            self::CYCLE => $project->gefDatabaseCycle?->code,
            default => throw new InvalidArgumentException("{$field} isn't kept apart from GEF's value."),
        };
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
            'gef_scope' => $project->gef_scope?->value,
            'gef_countries' => array_values($project->gef_countries ?? []),
            'gef_project_type' => $project->gef_project_type?->value,
            'gef_funding_source' => $project->gef_funding_source?->value,
            'gef_co_financing_usd' => $project->gef_co_financing_usd,
            self::CYCLE => $project->cycle?->code,
            self::FOCAL_AREAS => array_values($project->gef_focal_areas ?? []),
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
