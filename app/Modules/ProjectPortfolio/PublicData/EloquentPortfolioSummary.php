<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use App\Modules\ProjectPortfolio\Models\Project;
use App\Shared\Contracts\PortfolioSummary;
use App\Shared\DTOs\PortfolioSummaryData;

/** The headline figures on the home page, from published projects only. */
final class EloquentPortfolioSummary implements PortfolioSummary
{
    public function getSummary(): PortfolioSummaryData
    {
        // Sums stay in PostgreSQL's exact numeric type and arrive as strings,
        // so no amount passes through a float.
        $totals = Project::query()->published()->toBase()
            ->selectRaw('count(*) as projects')
            ->selectRaw('count(distinct cycle_id) as cycles')
            ->selectRaw('count(gef_grant_usd) as grants_known')
            ->selectRaw('sum(gef_grant_usd) as grants')
            ->selectRaw('count(gef_co_financing_usd) as co_financing_known')
            ->selectRaw('sum(gef_co_financing_usd) as co_financing')
            ->selectRaw('max(gef_source_as_of) as source_as_of')
            ->first();

        $projects = (int) ($totals->projects ?? 0);

        return new PortfolioSummaryData(
            projectCount: $projects,
            representedCycleCount: (int) ($totals->cycles ?? 0),
            gefGrantUsd: $this->total($projects, $totals->grants_known ?? 0, $totals->grants ?? null),
            coFinancingUsd: $this->total($projects, $totals->co_financing_known ?? 0, $totals->co_financing ?? null),
            sourceAsOf: isset($totals->source_as_of) ? (string) $totals->source_as_of : null,
        );
    }

    /**
     * A total is shown only when every published project has the amount.
     * Adding up only the known ones would understate it, so a gap makes it
     * unavailable (null), as the contract says.
     */
    private function total(int $projects, int|string $known, int|string|null $sum): ?string
    {
        if ((int) $known !== $projects) {
            return null;
        }

        return $projects === 0 ? '0.00' : (string) $sum;
    }
}
