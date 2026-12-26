<?php

namespace App\Modules\AnalyticsIntelligence\Star;

use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Database\Eloquent\Builder;

/**
 * The GEF cycles STAR covers (step 10e, S11): GEF-5 onwards, when STAR
 * began. A later cycle, such as GEF-10, joins as soon as it is in the
 * cycles table.
 */
final class StarCycles
{
    /** The first cycle with STAR: GEF-5. */
    public const int FIRST = 5;

    public static function covers(?Cycle $cycle): bool
    {
        return $cycle !== null
            && preg_match('/^GEF-(\d{1,3})$/', $cycle->code, $match) === 1
            && (int) $match[1] >= self::FIRST;
    }

    /** @return Builder<Cycle> STAR's cycles, oldest first */
    public static function query(): Builder
    {
        return Cycle::query()
            ->whereRaw("cycles.code ~ '^GEF-[0-9]{1,3}$'")
            ->whereRaw('substring(cycles.code from 5)::int >= ?', [self::FIRST])
            ->orderBy('cycles.starts_on');
    }

    /**
     * Only the projects in STAR's cycles.
     *
     * @param  Builder<Project>  $projects
     * @return Builder<Project>
     */
    public static function projects(Builder $projects): Builder
    {
        return $projects->whereIn('projects.cycle_id', self::query()->select('cycles.id'));
    }

    /** Why the project has no STAR use to enter; null when it may have some. */
    public static function whyNone(Project $project): ?string
    {
        $cycle = $project->cycle;

        return match (true) {
            $cycle === null => 'The project has no GEF cycle yet, so its STAR use can’t count against an allocation. Set its cycle first.',
            ! self::covers($cycle) => "STAR began with GEF-5, and the project is in {$cycle->name}, so it has no STAR use.",
            default => null,
        };
    }
}
