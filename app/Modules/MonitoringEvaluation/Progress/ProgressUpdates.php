<?php

namespace App\Modules\MonitoringEvaluation\Progress;

use App\Models\User;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\MonitoringEvaluation\Models\ProgressUpdate;
use App\Modules\MonitoringEvaluation\Tracking\TrackingRefused;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Facades\DB;

/**
 * The progress updates the public sees (step 9c). An approved update is
 * written here from what was sent, and the project page shows the one with
 * the latest period at once. An approver can take one off the public site
 * at once, with a reason, as with a project: it only removes public data,
 * and may be urgent. Then the page shows the latest one left, if any.
 * Every change goes to the audit log.
 */
final readonly class ProgressUpdates
{
    public const int MAX_REASON_LENGTH = 1000;

    public function __construct(
        private Gate $gate,
        private AuditTrail $audit,
    ) {}

    /**
     * Called by ProgressUpdateApproval inside Approvals' transaction, with
     * the project locked and the update checked.
     *
     * @throws AuthorizationException when the approver may not publish the project's data
     */
    public function publish(User $approver, Project $project, ApprovalItem $item, ProgressSnapshot $update): ProgressUpdate
    {
        $this->gate->forUser($approver)->authorize('publish', $project);
        $writer = $item->latestRevision->submitter;

        $published = new ProgressUpdate;
        $published->forceFill([
            'project_id' => $project->getKey(),
            'approval_item_id' => $item->getKey(),
            'period_start' => $update->periodStart,
            'period_end' => $update->periodEnd,
            'status' => $update->status,
            'summary' => $update->summary,
            'milestones' => $update->milestoneTitles(),
            'written_by' => $writer->getKey(),
            'approved_by' => $approver->getKey(),
            'approved_at' => now(),
        ])->save();

        $this->audit->record(AuditEvent::ProgressUpdatePublished, $project, [
            'period' => $update->period(),
            'status' => $update->status?->label() ?? 'Not given',
            'milestones' => $update->milestones === [] ? 'None' : implode('; ', $update->milestoneTitles()),
            'written_by' => $writer->name,
            'approved_in' => "item #{$item->id}",
        ], $approver);

        $project->unsetRelation('latestPublicProgress');

        return $published;
    }

    /**
     * @throws AuthorizationException when the user may not take the project's data off the public site
     * @throws TrackingRefused when the reason is missing or too long, or it was taken off already
     */
    public function takeOff(User $user, ProgressUpdate $update, string $reason): ProgressUpdate
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new TrackingRefused('Give the reason. Nothing was changed.');
        }

        if (mb_strlen($reason) > self::MAX_REASON_LENGTH) {
            throw new TrackingRefused('The reason is longer than '.self::MAX_REASON_LENGTH.' characters. Nothing was changed.');
        }

        return DB::transaction(function () use ($user, $update, $reason): ProgressUpdate {
            $project = Project::query()->whereKey($update->project_id)->lockForUpdate()->firstOrFail();
            $this->gate->forUser($user)->authorize('unpublish', $project);

            $update = ProgressUpdate::query()
                ->whereKey($update->getKey())
                ->where('project_id', $project->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $update->isOnPublicSite()) {
                throw new TrackingRefused('Someone took this update off the public site already. Nothing was changed.');
            }

            $update->forceFill([
                'taken_off_at' => now(),
                'taken_off_by' => $user->getKey(),
                'taken_off_reason' => $reason,
            ])->save();

            $this->audit->record(AuditEvent::ProgressUpdateTakenOff, $project, [
                'period' => $update->period(),
                'reason' => $reason,
            ], $user);

            return $update;
        });
    }
}
