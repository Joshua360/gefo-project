<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Support\KenyasPart;
use App\Modules\ProjectPortfolio\Support\Usd;
use App\Shared\Contracts\PortfolioSummary;
use App\Shared\DTOs\PortfolioSummaryData;

/**
 * The headline figures on the home page, from published projects only,
 * counting Kenya's money once (J2, D21): KenyasPart says what of each
 * project's money is Kenya's, by the same rule as the dashboard. Amounts
 * are added up in whole cents, never in floating point.
 */
final class EloquentPortfolioSummary implements PortfolioSummary
{
    public function getSummary(): PortfolioSummaryData
    {
        $projects = Project::query()->published()->get([
            'id', 'cycle_id', 'gef_scope', 'gef_project_type', 'gef_kenya_share_percent',
            'gef_grant_usd', 'gef_co_financing_usd', 'gef_source_as_of',
        ]);

        $national = 0;
        $cycles = [];
        $asOf = null;
        $grants = [];
        $coFinancing = [];

        foreach ($projects as $project) {
            $share = $project->gef_kenya_share_percent === null ? null : (string) $project->gef_kenya_share_percent;
            $national += ProjectScope::of($project->gef_scope, $share) === ProjectScope::National ? 1 : 0;

            if ($project->cycle_id !== null) {
                $cycles[$project->cycle_id] = true;
            }

            $date = $project->gef_source_as_of?->toDateString();

            if ($date !== null && ($asOf === null || $date > $asOf)) {
                $asOf = $date;
            }

            $part = KenyasPart::forProject($project);

            if ($part->count->counts()) {
                $grants[] = $part->part(self::cents($project->gef_grant_usd));
                $coFinancing[] = $part->part(self::cents($project->gef_co_financing_usd));
            }
        }

        return new PortfolioSummaryData(
            projectCount: $national,
            representedCycleCount: count($cycles),
            gefGrantUsd: self::total($grants),
            coFinancingUsd: self::total($coFinancing),
            sourceAsOf: $asOf,
            regionalProjectCount: $projects->count() - $national,
        );
    }

    private static function cents(mixed $amount): ?int
    {
        return $amount === null ? null : Usd::cents((string) $amount);
    }

    /**
     * A total is shown only when every project it counts has the amount.
     * Adding up only the known ones would understate it, so a gap makes it
     * unavailable (null), as the contract says.
     *
     * @param  list<int|null>  $parts  Kenya's part of each counted project's amount
     */
    private static function total(array $parts): ?string
    {
        $total = 0;

        foreach ($parts as $part) {
            if ($part === null) {
                return null;
            }

            $total += $part;
        }

        return Usd::amount($total);
    }
}
