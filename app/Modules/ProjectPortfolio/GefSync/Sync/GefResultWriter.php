<?php

namespace App\Modules\ProjectPortfolio\GefSync\Sync;

use App\Modules\ProjectPortfolio\GefSync\Parsing\FeedResult;
use App\Modules\ProjectPortfolio\Models\GefResult;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Support\Quantity;

/**
 * Keeps a project's GEF results the same as GEF's files list them. They are
 * GEF's own figures, shown beside the indicators staff track: nobody corrects
 * them, so a change is applied at once and logged, never sent for review.
 */
final class GefResultWriter
{
    /** The name the sync log gives these changes. */
    public const string FIELD = 'gef_results';

    /**
     * @param  list<FeedResult>  $results
     * @return array{0: list<list<string|null>>, 1: list<list<string|null>>}|null
     *                                                                            the results before and after, sorted, or null when nothing changed
     */
    public function write(Project $project, array $results): ?array
    {
        $old = self::sorted($project->gefResults()->get()->map(static fn (GefResult $result): array => $result->values())->all());
        $new = self::sorted(array_map(static fn (FeedResult $result): array => $result->values(), $results));

        if ($old === $new) {
            return null;
        }

        $project->gefResults()->delete();
        $now = now();

        foreach ($results as $result) {
            $row = new GefResult;
            $row->forceFill([
                'project_id' => $project->id,
                'indicator' => $result->indicator,
                'unit' => $result->unit,
                'period_start' => $result->periodStart,
                'period_end' => $result->periodEnd,
                'target' => $result->target,
                'actual' => $result->actual,
                'created_at' => $now,
            ])->save();
        }

        return [$old, $new];
    }

    /**
     * Results as the sync log and review screens show them: "Area of land and
     * ecosystems under restoration: target 1,600 Hectares, actual 0; ...".
     *
     * @param  array<mixed>  $results  lists of values, as FeedResult::values gives them
     */
    public static function describe(array $results): string
    {
        $lines = [];

        foreach ($results as $result) {
            if (! is_array($result) || ! is_string($result[0] ?? null)) {
                continue;
            }

            $unit = is_string($result[1] ?? null) ? $result[1] : null;
            $target = Quantity::withUnit($result[4] ?? null, $unit);
            $actual = Quantity::show($result[5] ?? null);
            $lines[] = "{$result[0]}: target ".($target === '' ? 'none' : $target).', actual '.($actual === '' ? 'none' : $actual);
        }

        return $lines === [] ? 'No results' : implode('; ', $lines);
    }

    /**
     * Sorted the same way whatever order they come in, so a list GEF only
     * reordered is no change.
     *
     * @param  array<list<string|null>>  $results
     * @return list<list<string|null>>
     */
    private static function sorted(array $results): array
    {
        $results = array_values($results);
        usort($results, static fn (array $a, array $b): int => $a <=> $b);

        return $results;
    }
}
