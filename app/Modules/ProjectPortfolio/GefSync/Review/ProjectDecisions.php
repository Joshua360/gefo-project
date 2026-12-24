<?php

namespace App\Modules\ProjectPortfolio\GefSync\Review;

use App\Models\User;
use App\Modules\ProjectPortfolio\GefSync\Enums\ReviewResolution;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\DecisionRefused;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFields;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;

/** DC2: the review queue's items about a whole project: a new one, and one that left GEF's feed. */
final readonly class ProjectDecisions
{
    public function __construct(private ReviewItems $items) {}

    /**
     * A clerk checked a new project from GEF, and its cycle, against GEF's
     * website. The cycle they give is confirmed: later syncs keep it even if
     * GEF's approval date suggests another. Without one, the sync goes on
     * deriving it. The project stays a draft for an approver (AP2).
     *
     * @throws AuthorizationException|DecisionRefused
     */
    public function confirmNewProject(User $user, SyncChange $item, ?Cycle $cycle, string $reason): SyncChange
    {
        return $this->items->decide($user, $item, SyncChangeKind::NewProject, ReviewResolution::Confirmed, $reason,
            function (Project $project, SyncChange $item) use ($cycle): array {
                $derived = $project->cycle_is_derived ? $project->cycle?->code : null;

                $project->forceFill(['cycle_id' => $cycle?->id, 'cycle_is_derived' => false])->save();
                $project->setRelation('cycle', $cycle);

                // A derived cycle waiting for review is answered by the confirmation.
                $project->openReviewItems()
                    ->where('kind', SyncChangeKind::FieldChanged->value)
                    ->where('field', SyncedFields::CYCLE)
                    ->get()
                    ->each(static fn (SyncChange $waiting) => $waiting->supersede("Answered when staff confirmed the new project, item #{$item->id}."));

                return [
                    'cycle' => $cycle === null ? 'none, so the sync derives it' : $cycle->code,
                    'derived_cycle' => $derived ?? 'none',
                ];
            },
        );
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
