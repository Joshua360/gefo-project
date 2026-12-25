<?php

namespace App\Modules\BusinessProcesses\Policies;

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\ApprovalKind;
use App\Modules\BusinessProcesses\Approvals\ApprovalKinds;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Access\StaffAccess;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\ProjectPortfolio\Models\Project;

/**
 * Who reaches Approvals (step 9). OFP approvers and the super admin
 * (projects.publish) see and decide every item on the projects they reach.
 * The people who may send a kind see the items of that kind on the projects
 * they reach, so they can follow, fix and withdraw them. Everything needs an
 * active account with two-factor (StaffAccess). Items are created and
 * changed only by Approvals, never edited or deleted by hand.
 */
final class ApprovalItemPolicy
{
    public function __construct(
        private readonly StaffAccess $access,
        private readonly ApprovalKinds $kinds,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->mayApprove($user) || $this->kindsUserMaySend($user) !== [];
    }

    public function view(User $user, ApprovalItem $item): bool
    {
        if (! Project::query()->whereKey($item->project_id)->visibleTo($user)->exists()) {
            return false;
        }

        return $this->mayApprove($user) || in_array($item->kind, $this->kindsUserMaySend($user), true);
    }

    /** Take, put back, approve, return and reject. Whether the step fits the item is Approvals' check. */
    public function decide(User $user, ApprovalItem $item): bool
    {
        return $this->mayApprove($user)
            && Project::query()->whereKey($item->project_id)->visibleTo($user)->exists();
    }

    /** Sending a kind for approval, for a project. */
    public function submit(User $user, ApprovalKind $kind, Project $project): bool
    {
        return $this->access->allows($user, $kind->submitPermission())
            && $project->isVisibleTo($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ApprovalItem $item): bool
    {
        return false;
    }

    public function delete(User $user, ApprovalItem $item): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, ApprovalItem $item): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, ApprovalItem $item): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, ApprovalItem $item): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }

    /** "Approve and publish project content" in the user journeys' access table. */
    public function mayApprove(User $user): bool
    {
        return $this->access->allows($user, Permission::ProjectsPublish);
    }

    /**
     * The keys of the kinds the user may send, on the projects they reach.
     *
     * @return list<string>
     */
    public function kindsUserMaySend(User $user): array
    {
        $keys = [];

        foreach ($this->kinds->all() as $kind) {
            if ($this->access->allows($user, $kind->submitPermission())) {
                $keys[] = $kind->key();
            }
        }

        return $keys;
    }
}
