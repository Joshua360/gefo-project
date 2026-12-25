<?php

namespace App\Modules\MonitoringEvaluation\Tracking;

use App\Models\User;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;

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
}
