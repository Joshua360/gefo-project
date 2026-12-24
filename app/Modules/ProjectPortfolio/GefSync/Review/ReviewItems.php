<?php

namespace App\Modules\ProjectPortfolio\GefSync\Review;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\ProjectPortfolio\GefSync\Enums\ReviewResolution;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeStatus;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\DecisionRefused;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\Models\Project;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The steps every decision in the review queue shares (DC2). In one
 * transaction it locks the project, so a sync can't change it meanwhile;
 * checks the user may decide the item; checks the item is still open and of
 * the kind the decision answers; applies the decision; records who decided,
 * when and why; and writes the audit log. A refusal or an error changes
 * nothing.
 */
final readonly class ReviewItems
{
    /** What decide() loads with the project, for the decisions and SyncedFields. */
    private const array PROJECT_RELATIONS = ['cycle', 'implementingAgencies', 'locations', 'overrides'];

    public function __construct(
        private Gate $gate,
        private AuditTrail $audit,
        private ManualProjectMerge $merge,
    ) {}

    /**
     * @param  Closure(Project, SyncChange, string): array<string, string>  $apply  makes the decision's changes, given the project, the item and the reason, and returns what the audit log keeps
     *
     * @throws AuthorizationException when the user may not decide the item
     * @throws DecisionRefused when the item was decided already, isn't of that kind, the reason is missing, or the decision doesn't fit
     */
    public function decide(User $user, SyncChange $item, SyncChangeKind $kind, ReviewResolution $resolution, string $reason, Closure $apply): SyncChange
    {
        $reason = self::reason($reason);

        return DB::transaction(function () use ($user, $item, $kind, $resolution, $reason, $apply): SyncChange {
            $project = Project::query()
                ->with(self::PROJECT_RELATIONS)
                ->whereKey($item->project_id)
                ->lockForUpdate()
                ->firstOrFail();
            $item = SyncChange::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();
            $item->setRelation('project', $project);

            $this->gate->forUser($user)->authorize('decide', $item);

            if (! $item->isOpen()) {
                throw new DecisionRefused("Item #{$item->id} was decided already: {$item->resolution?->label()}. Nothing was changed.");
            }

            if ($item->kind !== $kind) {
                throw new DecisionRefused("Item #{$item->id} is about something else ({$item->kind->label()}). Nothing was changed.");
            }

            $details = $apply($project, $item, $reason);
            $this->close($user, $project, $item, $resolution, $reason, $details);
            $this->merge->afterDecision($project, $user);

            return $item;
        });
    }

    /**
     * Closes another open item the same decision answers, such as the same
     * unknown agency on another project. Call it inside decide()'s $apply,
     * with that item's project locked.
     *
     * @param  array<string, string>  $details
     */
    public function closeAlongside(User $user, Project $project, SyncChange $item, ReviewResolution $resolution, string $reason, array $details): void
    {
        $this->gate->forUser($user)->authorize('decide', $item);
        $this->close($user, $project, $item, $resolution, $reason, $details);
    }

    /**
     * A reason is required for every decision (DC2), and kept in full.
     *
     * @throws DecisionRefused when it is empty or too long
     */
    public static function reason(string $reason): string
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new DecisionRefused('Give a reason for the decision. Nothing was changed.');
        }

        if (mb_strlen($reason) > SyncChange::MAX_REASON_LENGTH) {
            throw new DecisionRefused('The reason is longer than '.SyncChange::MAX_REASON_LENGTH.' characters. Nothing was changed.');
        }

        return $reason;
    }

    /** @param  array<string, string>  $details */
    private function close(User $user, Project $project, SyncChange $item, ReviewResolution $resolution, string $reason, array $details): void
    {
        $event = $resolution->auditEvent() ?? throw new LogicException('Only the sync closes an item as superseded.');

        $item->forceFill([
            'status' => SyncChangeStatus::Resolved,
            'resolution' => $resolution,
            'resolved_by' => $user->getKey(),
            'resolved_at' => now(),
            'resolution_reason' => $reason,
        ])->save();

        $this->audit->record($event, $project, ['item' => "#{$item->id}", ...$details, 'reason' => $reason], $user);
    }
}
