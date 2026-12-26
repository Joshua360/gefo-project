<?php

namespace App\Modules\AnalyticsIntelligence\Totals;

use App\Modules\AnalyticsIntelligence\Figures\ProjectFigures;
use Closure;

/**
 * Splits projects into groups and adds up each group. A project in several
 * groups, such as one with two focal areas, counts in each (step 10, S3); a
 * project in none counts on a last line of its own, so no project is left
 * out.
 */
final class PortfolioBreakdown
{
    /**
     * @param  list<ProjectFigures>  $figures
     * @param  array<int|string, string>  $groups  each group's label by its key, in the order to show them
     * @param  Closure(ProjectFigures): list<int|string>  $keysOf  the keys of the groups a project belongs to
     * @param  string  $noneLabel  the label of the line for projects in no group
     * @param  array<int|string, string>  $details  more about some groups, by key
     * @param  bool  $keepEmpty  whether to show groups no project belongs to
     * @return list<PortfolioRow>
     */
    public static function rows(
        array $figures,
        array $groups,
        Closure $keysOf,
        string $noneLabel,
        array $details = [],
        bool $keepEmpty = false,
    ): array {
        $members = [];
        $none = [];

        foreach ($figures as $project) {
            // A key with no group (never expected) counts as no group, so the project still shows.
            $keys = array_unique(array_filter(
                array_map('strval', $keysOf($project)),
                static fn (string $key): bool => array_key_exists($key, $groups),
            ));

            if ($keys === []) {
                $none[] = $project;

                continue;
            }

            foreach ($keys as $key) {
                $members[$key][] = $project;
            }
        }

        $rows = [];

        foreach ($groups as $key => $label) {
            $key = (string) $key;

            if ($keepEmpty || isset($members[$key])) {
                $rows[] = new PortfolioRow($key, $label, $details[$key] ?? null, PortfolioTotal::of($members[$key] ?? []));
            }
        }

        if ($none !== []) {
            $rows[] = new PortfolioRow(PortfolioRow::NONE, $noneLabel, null, PortfolioTotal::of($none));
        }

        return $rows;
    }
}
