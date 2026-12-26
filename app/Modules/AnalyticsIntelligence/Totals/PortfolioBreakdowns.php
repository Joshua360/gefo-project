<?php

namespace App\Modules\AnalyticsIntelligence\Totals;

use App\Modules\AnalyticsIntelligence\Figures\ProjectFigures;
use App\Modules\ProjectPortfolio\Enums\FocalArea;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Cycle;

/** The dashboard's three breakdowns (AP3): by cycle, by focal area and by implementing agency. */
final class PortfolioBreakdowns
{
    /**
     * Each project once, under its cycle, oldest cycle first.
     *
     * @param  list<ProjectFigures>  $figures
     * @return list<PortfolioRow>
     */
    public function byCycle(array $figures): array
    {
        return PortfolioBreakdown::rows(
            $figures,
            Cycle::query()->orderBy('starts_on')->orderBy('id')->pluck('code', 'id')->all(),
            static fn (ProjectFigures $project): array => $project->cycleId === null ? [] : [$project->cycleId],
            'No cycle yet',
        );
    }

    /**
     * Each of GEF's five focal areas, even one with no project, in the
     * portal's order; a project with several counts under each.
     *
     * @param  list<ProjectFigures>  $figures
     * @return list<PortfolioRow>
     */
    public function byFocalArea(array $figures): array
    {
        return PortfolioBreakdown::rows(
            $figures,
            FocalArea::options(),
            static fn (ProjectFigures $project): array => $project->focalAreas,
            'None set yet',
            keepEmpty: true,
        );
    }

    /**
     * Each implementing agency with a project, by its short name; a joint
     * project counts under each of its agencies.
     *
     * @param  list<ProjectFigures>  $figures
     * @return list<PortfolioRow>
     */
    public function byAgency(array $figures): array
    {
        $ids = array_values(array_unique(array_merge([], ...array_map(
            static fn (ProjectFigures $project): array => $project->agencyIds,
            $figures,
        ))));
        $agencies = Agency::query()->whereKey($ids)->orderBy('code')->orderBy('id')->get(['id', 'code', 'name']);

        return PortfolioBreakdown::rows(
            $figures,
            $agencies->pluck('code', 'id')->all(),
            static fn (ProjectFigures $project): array => $project->agencyIds,
            'No implementing agency',
            details: $agencies->pluck('name', 'id')->all(),
        );
    }
}
