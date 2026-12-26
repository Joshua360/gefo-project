<?php

namespace App\Modules\ProjectPortfolio\Filament\Resources\Projects;

use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunResource;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFieldText;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Models\ProjectLocation;
use App\Modules\ProjectPortfolio\Models\ProjectOverride;

/** A project in words, the same in the Projects list, its details and the publish buttons. */
final class ProjectText
{
    public static function cycle(Project $project): ?string
    {
        if ($project->cycle === null) {
            return null;
        }

        return $project->cycle_is_derived
            ? "{$project->cycle->code} (derived from the approval date)"
            : $project->cycle->code;
    }

    /** Such as "Biodiversity, Land Degradation"; null while none are set. */
    public static function focalAreas(Project $project): ?string
    {
        $areas = array_filter($project->gef_focal_areas ?? [], is_string(...));

        return $areas === [] ? null : implode(', ', $areas);
    }

    public static function agencies(Project $project): string
    {
        return $project->implementingAgencies
            ->map(static fn (Agency $agency): string => $agency->code)
            ->sort()
            ->implode(', ');
    }

    public static function locations(Project $project): string
    {
        return $project->locations
            ->map(static fn (ProjectLocation $location): string => $location->name)
            ->sort()
            ->implode(', ');
    }

    /** Where the project came from, and whether GEF still lists it. */
    public static function source(Project $project): string
    {
        $source = $project->source === ProjectSource::Manual ? 'Entered by hand' : 'GEF’s IATI files';

        return $project->gef_left_feed_at === null
            ? $source
            : $source.'; no longer in GEF’s feed since '.$project->gef_left_feed_at->setTimezone(SyncRunResource::displayTimezone())->format('j M Y');
    }

    /** Published, or a draft, with where its request to publish it is in Approvals. */
    public static function visibility(Project $project): string
    {
        if ($project->visibility === ProjectVisibility::Published) {
            return 'Published';
        }

        return match ($project->publicationApproval?->status) {
            ApprovalStatus::Submitted, ApprovalStatus::InReview => 'Draft, waiting for approval',
            ApprovalStatus::Returned => 'Draft, returned for changes',
            default => 'Draft',
        };
    }

    public static function publishedOn(Project $project): ?string
    {
        return $project->published_at?->setTimezone(SyncRunResource::displayTimezone())->format('j M Y, H:i');
    }

    /**
     * How many items wait in the review queue. The list and the details load
     * the count with the project; after a change, it is counted again.
     */
    public static function waiting(Project $project): int
    {
        $count = $project->getAttribute('open_review_items_count');

        return is_int($count) ? $count : $project->openReviewItems()->count();
    }

    /** The items waiting, such as "#12 New project; #15 GEF changed a field (GEF grant)". */
    public static function waitingItems(Project $project): string
    {
        return $project->openReviewItems()->orderBy('id')->get()
            ->map(static fn (SyncChange $item): string => "#{$item->id} {$item->kind->label()}"
                .($item->field === null ? '' : ' ('.SyncedFieldText::label($item->field).')'))
            ->implode('; ');
    }

    /** Whether staff corrected the field, so the portal shows its own value. */
    public static function isCorrected(Project $project, string $field): bool
    {
        return $project->overrides->contains(static fn (ProjectOverride $override): bool => $override->field === $field);
    }

    /** What to check before publishing, in a sentence each. */
    public static function beforePublishing(Project $project): string
    {
        $notes = ['The public site will list it and count it in the totals.'];

        if ($project->gef_left_feed_at !== null) {
            $notes[] = 'GEF’s feed no longer lists it.';
        }

        if ($project->cycle_is_derived) {
            $notes[] = 'Its cycle is derived from the approval date, not confirmed.';
        }

        if ($project->overrides->isNotEmpty()) {
            $notes[] = 'It shows staff corrections of these fields: '.$project->overrides
                ->map(static fn (ProjectOverride $override): string => SyncedFieldText::label($override->field))
                ->sort()
                ->implode(', ').'.';
        }

        return implode(' ', $notes);
    }
}
