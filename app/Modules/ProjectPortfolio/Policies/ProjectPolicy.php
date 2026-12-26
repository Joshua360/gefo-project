<?php

namespace App\Modules\ProjectPortfolio\Policies;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\StaffAccess;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\ProjectPortfolio\Models\Project;

/**
 * Who may do what to a project. Everything is refused unless the account is
 * active, has two-factor where it is required, holds the permission and
 * reaches the project: every project for roles with projects.access_all,
 * otherwise only the projects they are assigned to or their agency
 * implements (Project::scopeVisibleTo).
 *
 * Projects come from the GEF sync, so nobody creates, edits or deletes one
 * through the usual screens. Those who work the review queue add a project
 * missing from GEF's feed (addByHand, DC4); GEF fields change through an
 * approved correction (proposeCorrection, DC3); focal areas, which GEF's
 * files don't carry, through setFocalAreas; tracking data (F02) through
 * updateTracking.
 */
final class ProjectPolicy
{
    public function __construct(private readonly StaffAccess $access) {}

    /** The Projects screen: anyone who may see projects' internal pages. */
    public function viewAny(User $user): bool
    {
        return $this->access->allows($user, Permission::ProjectsViewInternal);
    }

    public function view(User $user, Project $project): bool
    {
        return $this->viewInternal($user, $project);
    }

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

    /**
     * Step 10a: change the project's focal areas. Whoever may correct its
     * GEF fields may; on a published project the change goes to Approvals.
     */
    public function setFocalAreas(User $user, Project $project): bool
    {
        return $this->proposeCorrection($user, $project);
    }

    /**
     * DC4: add a project GEF's feed doesn't list, as a draft sent for
     * approval. For those who work the review queue across the portfolio
     * (clerks, OFP approvers and the super admin), as merging it with GEF's
     * record later is theirs too.
     */
    public function addByHand(User $user): bool
    {
        return $this->access->allows($user, Permission::SyncResolve)
            && $this->access->allows($user, Permission::ProjectsAccessAll);
    }

    public function viewRestrictedDocuments(User $user, Project $project): bool
    {
        return $this->allows($user, Permission::DocumentsViewRestricted, $project);
    }

    public function uploadDocuments(User $user, Project $project): bool
    {
        return $this->allows($user, Permission::DocumentsUpload, $project);
    }

    /** Whether the user may publish the project; whether it is ready is ProjectPublishing's check. */
    public function publish(User $user, Project $project): bool
    {
        return $this->allows($user, Permission::ProjectsPublish, $project);
    }

    public function unpublish(User $user, Project $project): bool
    {
        return $this->publish($user, $project);
    }

    /** Ask the agency staff who reach the project for an update (step 10d). */
    public function requestUpdate(User $user, Project $project): bool
    {
        return $this->allows($user, Permission::UpdatesRequest, $project);
    }

    /** Enter or change the project's STAR use (step 10e). */
    public function setStarUse(User $user, Project $project): bool
    {
        return $this->allows($user, Permission::StarManage, $project);
    }

    /** Mark a request for an update on the project done (step 10d). */
    public function answerUpdateRequest(User $user, Project $project): bool
    {
        return $this->allows($user, Permission::UpdatesAnswer, $project);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Project $project): bool
    {
        return false;
    }

    public function delete(User $user, Project $project): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Project $project): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Project $project): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, Project $project): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }

    private function allows(User $user, Permission $permission, Project $project): bool
    {
        return $this->access->allows($user, $permission)
            && $project->isVisibleTo($user);
    }
}
