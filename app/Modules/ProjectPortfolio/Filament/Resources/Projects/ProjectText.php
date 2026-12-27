<?php

namespace App\Modules\ProjectPortfolio\Filament\Resources\Projects;

use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\ProjectPortfolio\Enums\KenyaCount;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunResource;
use App\Modules\ProjectPortfolio\FocalAreas\FocalAreaList;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFieldText;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Models\ProjectLocation;
use App\Modules\ProjectPortfolio\Models\ProjectOverride;
use App\Modules\ProjectPortfolio\Support\KenyasPart;

/** A project in words, the same in the Projects list, its details and the publish buttons. */
final class ProjectText
{
    public static function cycle(Project $project): ?string
    {
        $origin = self::cycleOrigin($project);

        return $origin === null ? $project->cycle?->code : "{$project->cycle?->code} ({$origin})";
    }

    /** Where a cycle staff haven't confirmed came from; null once they have, or while there is none. */
    public static function cycleOrigin(Project $project): ?string
    {
        if ($project->cycle === null || ! $project->cycle_is_derived) {
            return null;
        }

        return $project->cycle_id === $project->gef_database_cycle_id ? 'from GEF’s project database' : 'derived from the approval date';
    }

    /** Such as "Biodiversity, Land Degradation"; null while none are set. */
    public static function focalAreas(Project $project): ?string
    {
        $areas = array_filter($project->gef_focal_areas ?? [], is_string(...));

        return $areas === [] ? null : implode(', ', $areas);
    }

    /** Where the focal areas the portal shows come from. */
    public static function focalAreasSource(Project $project): string
    {
        return match (true) {
            $project->gef_database_focal_areas === null => 'Set by staff from GEF’s page for the project.',
            array_values($project->gef_focal_areas ?? []) === $project->gef_database_focal_areas => 'From GEF’s project database.',
            default => 'Set by staff. GEF’s project database lists '.FocalAreaList::describe($project->gef_database_focal_areas).'.',
        };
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
        $source = match (true) {
            $project->source === ProjectSource::Manual => 'Entered by hand',
            $project->iati_identifier === null => 'GEF’s project database',
            $project->gef_scope === null => 'GEF’s IATI files',
            default => 'GEF’s IATI files and project database',
        };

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

        $origin = self::cycleOrigin($project);

        if ($origin !== null) {
            $notes[] = "Its cycle is {$origin}, not confirmed.";
        }

        if ($project->overrides->isNotEmpty()) {
            $notes[] = 'It shows staff corrections of these fields: '.$project->overrides
                ->map(static fn (ProjectOverride $override): string => SyncedFieldText::label($override->field))
                ->sort()
                ->implode(', ').'.';
        }

        return implode(' ', $notes);
    }

    /** How the project's money counts in Kenya's totals on the home page and the dashboard (J2, G3, G4). */
    public static function kenyasPart(Project $project): string
    {
        $part = KenyasPart::forProject($project);

        return match ($part->count) {
            KenyaCount::InFull => 'In full, as a national project.',
            KenyaCount::ByShare => 'By Kenya’s share, '.SyncedFieldText::value('gef_kenya_share_percent', (string) $part->sharePercent).', from GEF’s IATI files.',
            KenyaCount::Apart => 'Listed apart with its whole grant, not in the totals: GEF’s files don’t give Kenya’s share of this '.strtolower(($project->gef_scope ?? ProjectScope::Regional)->label()).' project.',
            KenyaCount::Programme => 'Never: a programme’s projects carry its money.',
        };
    }
}
