<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Shared\DTOs\PublicProjectData;

/** Turns a project row into the read-only data the public pages get. */
final class PublicProjectMapper
{
    /** The relations toData() reads, for eager loading. */
    public const array RELATIONS = ['cycle', 'implementingAgencies'];

    public function toData(Project $project): PublicProjectData
    {
        $agencies = $project->implementingAgencies
            ->map(static fn (Agency $agency): string => $agency->name)
            ->sort()
            ->values()
            ->all();

        return new PublicProjectData(
            gefId: $project->gef_project_id,
            title: $project->gef_title,
            cycle: $project->cycle->code ?? '',
            description: $project->gef_description ?? '',
            focalAreas: array_values($project->gef_focal_areas ?? []),
            implementingAgencies: $agencies,
            approvalStage: $project->gef_stage->label(),
            // Comes with monitoring (F02): the ratings in the latest approved report.
            implementationStatus: null,
            gefGrantUsd: $project->gef_grant_usd,
            coFinancingUsd: $project->gef_co_financing_usd,
            startDate: $project->gef_start_date?->toDateString(),
            endDate: $project->gef_end_date?->toDateString(),
            sourceAsOf: $project->gef_source_as_of?->toDateString(),
        );
    }
}
