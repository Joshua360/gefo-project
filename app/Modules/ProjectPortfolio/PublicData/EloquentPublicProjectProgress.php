<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use App\Modules\MonitoringEvaluation\Models\ProgressUpdate;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Shared\Contracts\PublicProjectProgress;
use App\Shared\DTOs\PublicProjectProgressData;

/**
 * The progress record on a public project page (step 9c): the approved
 * update with the latest period (Project::latestPublicProgress), as it was
 * approved. Nothing for a project that isn't published, or has no update on
 * the public site.
 */
final class EloquentPublicProjectProgress implements PublicProjectProgress
{
    public function latestForProject(string $gefId): ?PublicProjectProgressData
    {
        $project = Project::query()
            ->published()
            ->with('latestPublicProgress')
            ->where('gef_project_id', $gefId)
            ->first();
        $update = $project?->latestPublicProgress;

        if (! $update instanceof ProgressUpdate) {
            return null;
        }

        return new PublicProjectProgressData(
            gefId: $project->gef_project_id,
            reportingPeriod: $update->period(),
            implementationStatus: $update->status?->label(),
            summary: $update->summary,
            milestones: $update->milestones,
            publishedAt: $update->approved_at->toIso8601String(),
        );
    }
}
