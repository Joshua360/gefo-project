<?php

namespace App\Modules\MonitoringEvaluation\Progress;

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\ApprovalField;
use App\Modules\BusinessProcesses\Approvals\ApprovalKind;
use App\Modules\BusinessProcesses\Approvals\ApprovalRefused;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\MonitoringEvaluation\Enums\MilestoneStatus;
use App\Modules\MonitoringEvaluation\Enums\ProgressStatus;
use App\Modules\MonitoringEvaluation\Models\Milestone;
use App\Modules\MonitoringEvaluation\Models\ProgressUpdate;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\MonitoringEvaluation\Tracking\TrackingRefused;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * A public progress update (step 9c): staff who track a project write the
 * period, a summary, the milestones reached and, if they choose, a status.
 * Once an approver approves it, the project page shows it under Progress
 * (PublicProjectProgress), and its status as the project's implementation
 * status, as long as no update with a later period is public. One update
 * waits per project at a time.
 *
 * The milestones reached are those marked done in the Milestones tab. The
 * snapshot keeps their names as they were when it was sent, which is what
 * the public sees; if one is no longer done by the time an approver
 * decides, the update can only be returned.
 */
final readonly class ProgressUpdateApproval implements ApprovalKind
{
    public const string KEY = 'progress_update';

    public function __construct(private ProgressUpdates $updates) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Publish a progress update';
    }

    public function describe(array $snapshot, Project $project): string
    {
        return 'Progress update, '.ProgressSnapshot::fromArray($snapshot)->period();
    }

    /** Whoever tracks the project writes its updates (AS2). */
    public function submitPermission(): Permission
    {
        return Permission::ProjectsEditTracking;
    }

    public function needsReason(): bool
    {
        return false;
    }

    /** $proposal is the update as the form gives it, with the chosen milestones' ids. */
    public function snapshot(Project $project, ?int $subjectId, array $proposal): array
    {
        try {
            $input = ProgressUpdateInput::check($proposal);
        } catch (TrackingRefused $refusal) {
            throw new ApprovalRefused($refusal->getMessage(), previous: $refusal);
        }

        $update = new ProgressSnapshot(
            $input['period_start'],
            $input['period_end'],
            $input['status'] === null ? null : ProgressStatus::from($input['status']),
            $input['summary'],
            $this->milestonesReached($project, $input['milestones']),
        );

        $latest = self::latestPublic($project);

        if ($latest !== null && $latest->period_end > $update->periodEnd) {
            throw new ApprovalRefused("GEF {$project->gef_project_id}’s public page shows the update for {$latest->period()}, which ends later. "
                .'A new update must end on '.TrackingInput::show($latest->period_end).' or later, or it would never show. Nothing was changed.');
        }

        return $update->toArray();
    }

    public function proposal(array $snapshot): array
    {
        return ProgressSnapshot::fromArray($snapshot)->proposal();
    }

    public function whyNotSubmittable(Project $project, ?int $subjectId): ?string
    {
        return null;
    }

    public function compare(array $snapshot, Project $project, ?int $subjectId): array
    {
        $update = ProgressSnapshot::fromArray($snapshot);
        $public = $project->visibility === ProjectVisibility::Published ? self::latestPublic($project) : null;

        return [
            new ApprovalField('Period', $public?->period(), $update->period()),
            new ApprovalField('Implementation status', $public === null ? null : self::status($public->status), self::status($update->status)),
            new ApprovalField('Summary', $public?->summary, $update->summary),
            new ApprovalField('Milestones reached', $public === null ? null : self::names($public->milestones), self::names($update->milestoneTitles())),
        ];
    }

    public function whyNotApprovable(array $snapshot, Project $project, ?int $subjectId): ?string
    {
        $update = ProgressSnapshot::fromArray($snapshot);
        $done = $update->milestones === [] ? [] : Milestone::query()
            ->where('project_id', $project->getKey())
            ->whereKey($update->milestoneIds())
            ->where('status', MilestoneStatus::Done->value)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        $notDone = array_values(array_filter($update->milestones, static fn (array $milestone): bool => ! in_array($milestone['id'], $done, true)));

        if ($notDone !== []) {
            $names = implode(', ', array_map(static fn (array $milestone): string => "“{$milestone['title']}”", $notDone));

            return "GEF {$project->gef_project_id}’s milestones changed since the update was sent: {$names} ".(count($notDone) === 1 ? 'is' : 'are')
                .' no longer marked done. Return it, so it can be sent again as they are now.';
        }

        $latest = self::latestPublic($project);

        if ($latest !== null && $latest->period_end > $update->periodEnd) {
            return "GEF {$project->gef_project_id}’s public page shows a later update now, for {$latest->period()}, so this one would never show. Return or reject it.";
        }

        return null;
    }

    public function whatApprovingDoes(array $snapshot, Project $project): string
    {
        $update = ProgressSnapshot::fromArray($snapshot);

        if ($project->visibility !== ProjectVisibility::Published) {
            return "GEF {$project->gef_project_id} is a draft, so the public sees this update once the project is published.";
        }

        $latest = self::latestPublic($project);
        $replacing = $latest === null ? '' : ", in place of the one for {$latest->period()}";
        $status = $update->status === null
            ? 'the project shows no implementation status, as the update gives none'
            : "the project’s implementation status becomes “{$update->status->label()}”";

        return "GEF {$project->gef_project_id}’s public page shows this update under Progress at once{$replacing}, and {$status}.";
    }

    /**
     * @throws AuthorizationException when the approver may not publish the project's data
     */
    public function publish(User $approver, ApprovalItem $item, array $snapshot, Project $project): void
    {
        $this->updates->publish($approver, $project, $item, ProgressSnapshot::fromArray($snapshot));
    }

    /**
     * The chosen milestones, as they are now, in the order they were done.
     * Each must be the project's and marked done.
     *
     * @param  list<int>  $ids
     * @return list<array{id: int, title: string, done_on: string}>
     *
     * @throws ApprovalRefused
     */
    private function milestonesReached(Project $project, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $milestones = Milestone::query()
            ->where('project_id', $project->getKey())
            ->whereKey($ids)
            ->orderBy('completed_on')
            ->orderBy('id')
            ->get();

        if ($milestones->count() !== count($ids)) {
            throw new ApprovalRefused('A milestone you chose isn’t on this project’s list any more. Choose them again. Nothing was changed.');
        }

        $reached = [];

        foreach ($milestones as $milestone) {
            if ($milestone->status !== MilestoneStatus::Done || $milestone->completed_on === null) {
                throw new ApprovalRefused("“{$milestone->title}” isn’t marked done. Mark it done in the Milestones tab first, or leave it out. Nothing was changed.");
            }

            $reached[] = ['id' => (int) $milestone->getKey(), 'title' => $milestone->title, 'done_on' => $milestone->completed_on];
        }

        return $reached;
    }

    /** The update the public page shows, or would once the project is published. */
    private static function latestPublic(Project $project): ?ProgressUpdate
    {
        return ProgressUpdate::query()
            ->where('project_id', $project->getKey())
            ->onPublicSite()
            ->latestFirst()
            ->first();
    }

    private static function status(?ProgressStatus $status): string
    {
        return $status?->label() ?? 'Not given';
    }

    /** @param  list<string>  $names */
    private static function names(array $names): string
    {
        return $names === [] ? 'None' : implode('; ', $names);
    }
}
