<?php

namespace App\Modules\ProjectPortfolio\GefSync\Review;

use App\Models\User;
use App\Modules\ProjectPortfolio\FocalAreas\FocalAreaList;
use App\Modules\ProjectPortfolio\FocalAreas\InvalidFocalAreas;
use App\Modules\ProjectPortfolio\GefSync\Enums\ReviewResolution;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\DecisionRefused;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFields;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/** DC2: the review queue's items about a whole project: a new one, and one that left GEF's feed. */
final readonly class ProjectDecisions
{
    public function __construct(private ReviewItems $items) {}

    /**
     * A clerk checked a new project from GEF, its cycle and its focal areas,
     * against GEF's website. Where GEF's project database gives them, the
     * draft has them already, so the clerk checks rather than types (G7).
     * The cycle they give is confirmed: GEF's approval date no longer changes
     * it, and GEF's database changes it only while it is GEF's value. Without
     * one, the sync goes on filling it from GEF. Focal areas are required:
     * GEF's database lacks them for a few projects. The project stays a draft
     * for an approver (AP2).
     *
     * @param  mixed  $focalAreas  the names chosen, checked by FocalAreaList
     *
     * @throws AuthorizationException|DecisionRefused
     */
    public function confirmNewProject(User $user, SyncChange $item, ?Cycle $cycle, mixed $focalAreas, string $reason): SyncChange
    {
        try {
            $areas = FocalAreaList::from($focalAreas);
        } catch (InvalidFocalAreas $invalid) {
            throw new DecisionRefused($invalid->getMessage().' Nothing was changed.', previous: $invalid);
        }

        return $this->items->decide($user, $item, SyncChangeKind::NewProject, ReviewResolution::Confirmed, $reason,
            fn (Project $project, SyncChange $item): array => $this->confirm($project, $item, $cycle, $areas));
    }

    /**
     * G7: confirms, with one reason, each new project waiting whose cycle and
     * focal areas are the ones GEF's project database gives. Each is
     * confirmed and audited as confirmNewProject would, on its own; one the
     * user may not decide, or that changed meanwhile, is left to confirm on
     * its own.
     *
     * @return int how many were confirmed
     *
     * @throws DecisionRefused when the reason is missing or too long
     */
    public function confirmFilledFromGef(User $user, string $reason): int
    {
        $reason = ReviewItems::reason($reason);
        $confirmed = 0;

        foreach (self::filledFromGef()->orderBy('id')->get() as $item) {
            try {
                $this->items->decide($user, $item, SyncChangeKind::NewProject, ReviewResolution::Confirmed, $reason,
                    function (Project $project, SyncChange $item): array {
                        if (! self::isFilledFromGef($project)) {
                            throw new DecisionRefused("GEF {$project->gef_project_id} changed meanwhile. Nothing was changed.");
                        }

                        return $this->confirm($project, $item, $project->cycle, FocalAreaList::from($project->gef_focal_areas)) + ['confirmed' => 'with the others GEF filled in'];
                    });
                $confirmed++;
            } catch (AuthorizationException|DecisionRefused) {
                continue;
            }
        }

        return $confirmed;
    }

    /**
     * The new projects waiting whose cycle and focal areas came from GEF's
     * project database and are still GEF's: G7 confirms them together.
     *
     * @return Builder<SyncChange>
     */
    public static function filledFromGef(): Builder
    {
        return SyncChange::query()
            ->open()
            ->where('kind', SyncChangeKind::NewProject->value)
            ->whereHas('project', static function (Builder $project): void {
                $project->whereNotNull('gef_database_cycle_id')
                    ->whereColumn('cycle_id', 'gef_database_cycle_id')
                    ->whereNotNull('gef_database_focal_areas')
                    ->whereRaw('gef_focal_areas = gef_database_focal_areas');
            });
    }

    private static function isFilledFromGef(Project $project): bool
    {
        return $project->gef_database_cycle_id !== null
            && $project->cycle_id === $project->gef_database_cycle_id
            && $project->gef_database_focal_areas !== null
            && FocalAreaList::same($project->gef_focal_areas, $project->gef_database_focal_areas);
    }

    /** @return array<string, string> what the audit log keeps */
    private function confirm(Project $project, SyncChange $item, ?Cycle $cycle, FocalAreaList $areas): array
    {
        $derived = $project->cycle_is_derived ? $project->cycle?->code : null;
        $fromDatabase = $project->cycle_id !== null && $project->cycle_id === $project->gef_database_cycle_id;
        $hadAreas = array_values($project->gef_focal_areas ?? []);

        $project->forceFill(['cycle_id' => $cycle?->id, 'cycle_is_derived' => false, 'gef_focal_areas' => $areas->values()])->save();
        $project->setRelation('cycle', $cycle);

        // A cycle from GEF waiting for review is answered by the confirmation.
        $project->openReviewItems()
            ->where('kind', SyncChangeKind::FieldChanged->value)
            ->where('field', SyncedFields::CYCLE)
            ->get()
            ->each(static fn (SyncChange $waiting) => $waiting->supersede("Answered when staff confirmed the new project, item #{$item->id}."));

        return [
            'cycle' => $cycle === null ? 'none, so the sync fills it from GEF' : $cycle->code,
            'derived_cycle' => $derived === null ? 'none' : $derived.($fromDatabase ? ', from GEF’s project database' : ', from the approval date'),
            'focal_areas' => $areas->text(),
            // Set on the draft's page, or by GEF's database, and changed when it was confirmed.
            ...($hadAreas === [] || $hadAreas === $areas->values() ? [] : ['focal_areas_were' => FocalAreaList::describe($hadAreas)]),
        ];
    }

    /**
     * A clerk saw that a project left GEF's feed. It stays as it is, with the
     * "No longer in GEF's feed" flag.
     *
     * @throws AuthorizationException|DecisionRefused
     */
    public function acknowledgeLeftFeed(User $user, SyncChange $item, string $reason): SyncChange
    {
        return $this->items->decide($user, $item, SyncChangeKind::LeftFeed, ReviewResolution::Acknowledged, $reason,
            static fn (Project $project): array => [
                'left_feed' => $project->gef_left_feed_at?->toDateString() ?? 'back in the feed',
            ],
        );
    }
}
