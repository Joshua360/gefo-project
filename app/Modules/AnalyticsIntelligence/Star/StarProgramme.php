<?php

namespace App\Modules\AnalyticsIntelligence\Star;

use App\Models\User;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Support\Usd;
use Illuminate\Database\Eloquent\Builder;

/**
 * How much of Kenya's STAR allocation each cycle has programmed (step 10e,
 * S12): the STAR use entered for the cycle's projects, drafts included as
 * the dashboard counts them (S1), and what remains. Projects whose STAR use
 * isn't entered are counted, so the remaining amount is never quietly
 * wrong. Like the dashboard, it counts only the projects the reader reaches.
 */
final class StarProgramme
{
    /** @return array<int, StarCycleFigures> by cycle id, oldest cycle first */
    public function forUser(User $user): array
    {
        $sums = [];

        foreach (StarArea::cases() as $area) {
            $sums[] = "coalesce(sum(star_uses.{$area->column()}), 0)::text as {$area->value}";
        }

        /** @var Builder<Project> $projects */
        $projects = StarCycles::projects(Project::query()->visibleTo($user));
        $rows = $projects
            ->leftJoin('star_uses', 'star_uses.project_id', '=', 'projects.id')
            ->groupBy('projects.cycle_id')
            ->selectRaw('projects.cycle_id, count(*) as projects, count(*) - count(star_uses.id) as not_entered, '.implode(', ', $sums))
            ->toBase()
            ->get()
            ->keyBy('cycle_id');

        $figures = [];

        foreach (StarCycles::query()->with('starAllocation')->get() as $cycle) {
            /** @var Cycle $cycle */
            $row = $rows->get($cycle->id);
            $allocated = [];
            $programmed = [];

            foreach (StarArea::cases() as $area) {
                $allocated[$area->value] = $cycle->starAllocation?->cents($area);
                $programmed[$area->value] = $row === null ? 0 : Usd::cents((string) $row->{$area->value});
            }

            $figures[$cycle->id] = new StarCycleFigures(
                cycle: $cycle,
                allocated: $allocated,
                programmed: $programmed,
                projects: $row === null ? 0 : (int) $row->projects,
                notEntered: $row === null ? 0 : (int) $row->not_entered,
            );
        }

        return $figures;
    }
}
