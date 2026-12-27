<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use App\Modules\ProjectPortfolio\Corrections\CorrectableFields;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Shared\DTOs\PublicProjectData;

/** Turns a project row into the read-only data the public pages get. */
final class PublicProjectMapper
{
    /** The relations toData() reads, for eager loading. */
    public const array RELATIONS = ['cycle', 'implementingAgencies', 'overrides', 'latestPublicProgress'];

    public function toData(Project $project): PublicProjectData
    {
        $agencies = $project->implementingAgencies
            ->map(static fn (Agency $agency): string => $agency->name)
            ->sort()
            ->values()
            ->all();
        $share = $project->gef_kenya_share_percent;

        return new PublicProjectData(
            gefId: $project->gef_project_id,
            title: $project->gef_title,
            cycle: $project->cycle->code ?? '',
            description: $project->gef_description ?? '',
            focalAreas: array_values($project->gef_focal_areas ?? []),
            implementingAgencies: $agencies,
            approvalStage: $project->gef_stage->label(),
            // The status in the progress update the project page shows (step 9c).
            implementationStatus: $project->latestPublicProgress?->status?->label(),
            gefGrantUsd: $project->gef_grant_usd,
            coFinancingUsd: $project->gef_co_financing_usd,
            startDate: $project->gef_start_date?->toDateString(),
            endDate: $project->gef_end_date?->toDateString(),
            sourceAsOf: $project->gef_source_as_of?->toDateString(),
            correctedFields: $this->correctedFields($project),
            inGefFeed: $project->source === ProjectSource::Iati && $project->gef_left_feed_at === null,
            scope: ProjectScope::of($project->gef_scope, $share === null ? null : (string) $share)->value,
            countries: array_values(array_map('strval', $project->gef_countries ?? [])),
        );
    }

    /**
     * The public fields staff corrected, in the order the DTO lists them.
     *
     * @return list<string>
     */
    private function correctedFields(Project $project): array
    {
        $corrected = $project->overrides->pluck('field')->all();

        return array_values(array_filter(CorrectableFields::PUBLIC_NAMES, static fn (string $field): bool => in_array($field, $corrected, true), ARRAY_FILTER_USE_KEY));
    }
}
