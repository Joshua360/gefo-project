<?php

namespace App\Modules\AnalyticsIntelligence\Star;

use App\Modules\ProjectPortfolio\Enums\FundingSource;
use App\Modules\ProjectPortfolio\Enums\GefProjectType;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Database\Eloquent\Builder;

/**
 * The GEF cycles STAR covers (step 10e, S11): GEF-5 onwards, when STAR
 * began. A later cycle, such as GEF-10, joins as soon as it is in the
 * cycles table. Within them, STAR leaves out on its own the projects GEF's
 * project database says are funded from a fund STAR doesn't allocate (G5),
 * and programmes (PFDs), whose projects carry their STAR use (G3). A project
 * from several trust funds, or one whose fund isn't known, stays in.
 */
final class StarCycles
{
    /** The first cycle with STAR: GEF-5. */
    public const int FIRST = 5;

    /** The funds STAR doesn't allocate (G5). */
    public const array OUTSIDE_STAR = [
        FundingSource::Ldcf, FundingSource::Sccf, FundingSource::Cbit, FundingSource::Gbff, FundingSource::Npif,
    ];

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
     * Only the projects STAR counts: those in STAR's cycles, less those
     * whyNone() leaves out for their fund or as programmes.
     *
     * @param  Builder<Project>  $projects
     * @return Builder<Project>
     */
    public static function projects(Builder $projects): Builder
    {
        return $projects
            ->whereIn('projects.cycle_id', self::query()->select('cycles.id'))
            ->where(static fn (Builder $type): Builder => $type
                ->whereNull('projects.gef_project_type')
                ->orWhere('projects.gef_project_type', '<>', GefProjectType::Programme->value))
            ->where(static fn (Builder $fund): Builder => $fund
                ->whereNull('projects.gef_funding_source')
                ->orWhereNotIn('projects.gef_funding_source', array_map(
                    static fn (FundingSource $source): string => $source->value,
                    self::OUTSIDE_STAR,
                )));
    }

    /** Why the project has no STAR use to enter; null when it may have some. */
    public static function whyNone(Project $project): ?string
    {
        $cycle = $project->cycle;
        $fund = $project->gef_funding_source;

        return match (true) {
            $cycle === null => 'The project has no GEF cycle yet, so its STAR use can’t count against an allocation. Set its cycle first.',
            ! self::covers($cycle) => "STAR began with GEF-5, and the project is in {$cycle->name}, so it has no STAR use.",
            $project->gef_project_type === GefProjectType::Programme => 'A programme’s STAR use is its projects’, so the programme itself has none.',
            $fund !== null && in_array($fund, self::OUTSIDE_STAR, true) => "GEF’s project database lists it as funded from the {$fund->label()}, which STAR doesn’t allocate, so it has no STAR use.",
            default => null,
        };
    }
}
