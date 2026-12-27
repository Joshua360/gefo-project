<?php

namespace App\Modules\ProjectPortfolio\Filament\Resources\ReviewItems;

use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeStatus;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFields;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFieldText;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Models\ProjectOverride;
use Illuminate\Support\Str;

/** An item in the review queue in words, the same in the list and in its details. */
final class ReviewItemText
{
    public static function project(SyncChange $item): string
    {
        return 'GEF '.$item->project->gef_project_id.' · '.Str::limit((string) $item->project->gef_title, 70);
    }

    /** What sort of question the item asks, such as "Conflict" or "New project". */
    public static function what(SyncChange $item): string
    {
        return match (true) {
            $item->status === SyncChangeStatus::Conflict => 'Conflict',
            $item->kind === SyncChangeKind::FieldChanged && $item->project->source === ProjectSource::Manual => 'Merge with GEF',
            default => $item->kind->label(),
        };
    }

    public static function color(SyncChange $item): string
    {
        return match (true) {
            $item->status === SyncChangeStatus::Conflict => 'danger',
            $item->kind === SyncChangeKind::NewProject => 'info',
            $item->kind === SyncChangeKind::LeftFeed => 'gray',
            default => 'warning',
        };
    }

    /** Where the new project's cycle came from, for the clerk confirming it; empty when it has none. */
    public static function cycleSource(Project $project): string
    {
        return match (true) {
            $project->cycle === null => '',
            $project->gef_database_cycle_id === $project->cycle_id => "GEF’s project database gives {$project->cycle->code}. ",
            $project->cycle_is_derived => "The sync derived {$project->cycle->code} from the approval date. ",
            default => '',
        };
    }

    public static function field(SyncChange $item): ?string
    {
        return $item->field === null ? null : SyncedFieldText::label($item->field);
    }

    /** What GEF's files say now. */
    public static function gefSays(SyncChange $item): ?string
    {
        $value = is_array($item->new_value) ? $item->new_value : [];

        return match ($item->kind) {
            SyncChangeKind::FieldChanged => SyncedFieldText::value($item->field, $item->new_value),
            SyncChangeKind::NewProject => is_string($value['title'] ?? null) ? $value['title'] : null,
            SyncChangeKind::UnknownAgency => self::agency($value),
            SyncChangeKind::LeftFeed => 'No longer lists the project',
            SyncChangeKind::ReturnedToFeed => null,
        };
    }

    /** What GEF's files said before, for a field change. */
    public static function gefSaid(SyncChange $item): ?string
    {
        return $item->kind === SyncChangeKind::FieldChanged ? SyncedFieldText::value($item->field, $item->old_value) : null;
    }

    /** What the portal shows for the field now. Needs the project's cycle, agencies and locations. */
    public static function portalShows(SyncChange $item): ?string
    {
        if ($item->kind !== SyncChangeKind::FieldChanged || $item->field === null || ! SyncedFields::isField($item->field)) {
            return null;
        }

        return SyncedFieldText::value($item->field, SyncedFields::fromProject($item->project)[$item->field]);
    }

    /** Why staff corrected the field, when they did. */
    public static function correction(SyncChange $item): ?string
    {
        $correction = $item->project->overrides->first(static fn (ProjectOverride $override): bool => $override->field === $item->field);

        return $correction === null ? null : "“{$correction->reason}”";
    }

    /** Who closed the item: a person, or the sync. */
    public static function decidedBy(SyncChange $item): ?string
    {
        if ($item->status !== SyncChangeStatus::Resolved) {
            return null;
        }

        return $item->resolvedBy->name ?? 'The GEF sync';
    }

    /** @param  array<array-key, mixed>  $value */
    private static function agency(array $value): string
    {
        $name = is_string($value['name'] ?? null) ? $value['name'] : 'No name';

        return is_string($value['ref'] ?? null) ? "{$name} (IATI reference {$value['ref']})" : "{$name} (no IATI reference)";
    }
}
