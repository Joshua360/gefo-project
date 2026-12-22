<?php

namespace App\Modules\ProjectPortfolio\Policies;

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\ProjectPortfolio\Models\Project;

/**
 * Who may do what to a project. Everything is refused unless the user has the
 * permission and can reach the project: every project for roles with
 * projects.access_all, otherwise only the projects they are assigned to.
 */
final class ProjectPolicy
{
    public function viewInternal(User $user, Project $project): bool
    {
        return $this->allows($user, Permission::ProjectsViewInternal, $project);
    }

    public function updateTracking(User $user, Project $project): bool
    {
        return $this->allows($user, Permission::ProjectsEditTracking, $project);
    }

    public function proposeCorrection(User $user, Project $project): bool
    {
        return $this->allows($user, Permission::ProjectsProposeCorrection, $project);
    }

    public function viewRestrictedDocuments(User $user, Project $project): bool
    {
        return $this->allows($user, Permission::DocumentsViewRestricted, $project);
    }

    public function uploadDocuments(User $user, Project $project): bool
    {
        return $this->allows($user, Permission::DocumentsUpload, $project);
    }

    public function publish(User $user, Project $project): bool
    {
        return $this->allows($user, Permission::ProjectsPublish, $project);
    }

    private function allows(User $user, Permission $permission, Project $project): bool
    {
        return $user->checkPermissionTo($permission->value)
            && $project->isVisibleTo($user);
    }
}
