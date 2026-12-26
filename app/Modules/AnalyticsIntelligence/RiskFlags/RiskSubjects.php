<?php

namespace App\Modules\AnalyticsIntelligence\RiskFlags;

use App\Modules\AnalyticsIntelligence\Figures\DisbursementInputs;
use App\Modules\MonitoringEvaluation\Models\Milestone;
use App\Modules\MonitoringEvaluation\Models\PirRating;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Support\Usd;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reads what the risk rules need about a set of projects, in three queries
 * however many projects there are: the projects with their disbursed
 * figures, their milestones, and their PIR ratings.
 */
final class RiskSubjects
{
    /**
     * @param  Builder<Project>  $projects  which projects to read
     * @return list<RiskSubject> by project id
     */
    public function of(Builder $projects): array
    {
        $query = (clone $projects)->toBase()->select([
            'projects.id', 'projects.gef_project_id', 'projects.gef_stage',
            'projects.gef_start_date', 'projects.gef_end_date', 'projects.gef_grant_usd',
        ]);
        $rows = DisbursementInputs::join($query)->orderBy('projects.id')->get();
        $ids = $rows->map(static fn (object $row): int => (int) $row->id)->all();

        if ($ids === []) {
            return [];
        }

        $milestones = Milestone::query()->whereIn('project_id', $ids)->orderBy('planned_on')->orderBy('id')->get()->groupBy('project_id');
        $latestPirs = PirRating::query()->whereIn('project_id', $ids)->orderByDesc('pir_year')->get()->unique('project_id')->keyBy('project_id');

        $subjects = [];

        foreach ($rows as $row) {
            $id = (int) $row->id;

            $subjects[] = new RiskSubject(
                projectId: $id,
                gefProjectId: (string) $row->gef_project_id,
                stage: is_string($row->gef_stage) ? ProjectStage::tryFrom($row->gef_stage) : null,
                startDate: $row->gef_start_date === null ? null : (string) $row->gef_start_date,
                endDate: $row->gef_end_date === null ? null : (string) $row->gef_end_date,
                grantCents: $row->gef_grant_usd === null ? null : Usd::cents((string) $row->gef_grant_usd),
                disbursed: DisbursementInputs::figure($row),
                milestones: array_values($milestones->get($id)?->all() ?? []),
                latestPir: $latestPirs->get($id),
            );
        }

        return $subjects;
    }
}
