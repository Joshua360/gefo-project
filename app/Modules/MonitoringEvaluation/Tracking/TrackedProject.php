<?php

namespace App\Modules\MonitoringEvaluation\Tracking;

use App\Models\User;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Eloquent\Model;

/**
 * The first step of every change to tracking data: lock the project for the
 * rest of the transaction, so changes to one project happen one at a time,
 * then check the user may change its tracking data (ProjectPolicy::
 * updateTracking: an active account with two-factor, projects.edit_tracking,
 * and the project within reach).
 */
final readonly class TrackedProject
{
    public function __construct(private Gate $gate) {}

    /** @throws AuthorizationException */
    public function lockFor(User $user, int $projectId): Project
    {
        $project = Project::query()->whereKey($projectId)->lockForUpdate()->firstOrFail();
        $this->gate->forUser($user)->authorize('updateTracking', $project);

        return $project;
    }

    /**
     * Locks the project a row of tracking data belongs to, as lockFor does,
     * then reads the row again, locked: someone may have changed or removed
     * it since the screen showed it.
     *
     * @template TRow of Model
     *
     * @param  TRow  $row
     * @param  string  $gone  what to say when it was removed meanwhile
     * @return array{0: Project, 1: TRow}
     *
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    public function lockRow(User $user, Model $row, string $gone): array
    {
        $project = $this->lockFor($user, (int) $row->getAttribute('project_id'));

        /** @var TRow|null $current */
        $current = $row->newQuery()
            ->whereKey($row->getKey())
            ->where('project_id', $project->id)
            ->lockForUpdate()
            ->first();

        if ($current === null) {
            throw new TrackingRefused($gone);
        }

        return [$project, $current];
    }
}
