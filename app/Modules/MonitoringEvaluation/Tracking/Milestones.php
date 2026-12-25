<?php

namespace App\Modules\MonitoringEvaluation\Tracking;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\MonitoringEvaluation\Enums\MilestoneStatus;
use App\Modules\MonitoringEvaluation\Models\Milestone;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * A project's milestones (AS2): staff who may change its tracking data add
 * them, mark them done, delayed or cancelled, and correct them. Internal
 * tracking data saves at once, with no approval, and every change is in the
 * audit log with what it was before (UJ5).
 *
 * A delay keeps the planned date and adds the new one, so a milestone that
 * slipped stays visible as delayed. To move a milestone's date, mark it
 * delayed; the planned date itself changes only while nothing else is
 * recorded about it.
 */
final readonly class Milestones
{
    public function __construct(
        private TrackedProject $projects,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    public function add(User $user, Project $project, string $title, mixed $plannedOn): Milestone
    {
        $title = TrackingInput::title($title);
        $plannedOn = TrackingInput::date($plannedOn, 'planned date');

        return DB::transaction(function () use ($user, $project, $title, $plannedOn): Milestone {
            $project = $this->projects->lockFor($user, $project->id);

            $milestone = new Milestone;
            $milestone->forceFill([
                'project_id' => $project->id,
                'title' => $title,
                'planned_on' => $plannedOn,
                'status' => MilestoneStatus::Planned,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ])->save();

            $this->audit->record(AuditEvent::MilestoneAdded, $project, ['milestone' => $title, 'planned' => $plannedOn], $user);

            return $milestone;
        });
    }

    /**
     * Corrects the name, and the planned date while the milestone is still
     * only planned.
     *
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    public function edit(User $user, Milestone $milestone, string $title, mixed $plannedOn): Milestone
    {
        $title = TrackingInput::title($title);
        $plannedOn = TrackingInput::date($plannedOn, 'planned date');

        return DB::transaction(function () use ($user, $milestone, $title, $plannedOn): Milestone {
            [$project, $milestone] = $this->lock($user, $milestone);

            if ($plannedOn !== $milestone->planned_on && $milestone->status !== MilestoneStatus::Planned) {
                throw new TrackingRefused('The planned date of a milestone marked '.mb_strtolower($milestone->status->label())
                    .' stays as it was. To give it a new date, mark it delayed. Nothing was changed.');
            }

            $before = self::describe($milestone);
            $milestone->forceFill(['title' => $title, 'planned_on' => $plannedOn]);

            return $this->save($user, $project, $milestone, AuditEvent::MilestoneChanged, $before);
        });
    }

    /**
     * Marks the milestone done (with the date it was done), delayed (with the
     * new date and why), cancelled (with why), or planned again.
     *
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    public function updateStatus(User $user, Milestone $milestone, MilestoneStatus $status, mixed $date = null, ?string $reason = null): Milestone
    {
        $completedOn = $status === MilestoneStatus::Done ? TrackingInput::pastDate($date, 'date it was done') : null;
        $revisedOn = $status === MilestoneStatus::Delayed ? TrackingInput::date($date, 'new date') : null;
        $reason = match ($status) {
            MilestoneStatus::Delayed => TrackingInput::note($reason, true, 'reason for the delay'),
            MilestoneStatus::Cancelled => TrackingInput::note($reason, true, 'reason for cancelling it'),
            MilestoneStatus::Done => TrackingInput::note($reason, false, 'note'),
            MilestoneStatus::Planned => null,
        };

        return DB::transaction(function () use ($user, $milestone, $status, $completedOn, $revisedOn, $reason): Milestone {
            [$project, $milestone] = $this->lock($user, $milestone);

            if ($revisedOn !== null && $revisedOn <= $milestone->planned_on) {
                throw new TrackingRefused('The new date must be after the planned date, '.TrackingInput::show($milestone->planned_on).'. Nothing was changed.');
            }

            $before = self::describe($milestone);
            $milestone->forceFill([
                'status' => $status,
                'completed_on' => $completedOn,
                'revised_on' => $revisedOn,
                'status_note' => $reason,
            ]);

            return $this->save($user, $project, $milestone, AuditEvent::MilestoneStatusChanged, $before);
        });
    }

    /**
     * Removes a milestone entered by mistake. The audit log keeps what it said.
     *
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    public function remove(User $user, Milestone $milestone): void
    {
        DB::transaction(function () use ($user, $milestone): void {
            [$project, $milestone] = $this->lock($user, $milestone);
            $before = self::describe($milestone);
            $milestone->delete();

            $this->audit->record(AuditEvent::MilestoneRemoved, $project, $before, $user);
        });
    }

    /**
     * Locks the project, checks the user, then reads the milestone again as it
     * is now.
     *
     * @return array{0: Project, 1: Milestone}
     *
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    private function lock(User $user, Milestone $milestone): array
    {
        $project = $this->projects->lockFor($user, $milestone->project_id);
        $current = Milestone::query()
            ->whereKey($milestone->getKey())
            ->where('project_id', $project->id)
            ->lockForUpdate()
            ->first();

        if ($current === null) {
            throw new TrackingRefused('Someone removed this milestone meanwhile. Nothing was changed.');
        }

        return [$project, $current];
    }

    /** @param  array<string, string|null>  $before */
    private function save(User $user, Project $project, Milestone $milestone, AuditEvent $event, array $before): Milestone
    {
        $after = self::describe($milestone);

        if ($after === $before) {
            return $milestone;
        }

        $milestone->forceFill(['updated_by' => $user->id])->save();
        $this->audit->record($event, $project, ['milestone' => $after['name'], 'before' => $before, 'after' => $after], $user);

        return $milestone;
    }

    /**
     * The milestone as the audit log shows it.
     *
     * @return array<string, string|null>
     */
    private static function describe(Milestone $milestone): array
    {
        return [
            'name' => $milestone->title,
            'planned' => $milestone->planned_on,
            'status' => $milestone->status->label(),
            'done on' => $milestone->completed_on,
            'new date' => $milestone->revised_on,
            'reason' => $milestone->status_note,
        ];
    }
}
