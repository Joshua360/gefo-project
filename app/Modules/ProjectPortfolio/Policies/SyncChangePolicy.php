<?php

namespace App\Modules\ProjectPortfolio\Policies;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\StaffAccess;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\Models\Project;

/**
 * The review queue (step 6b, DC2): clerks, OFP approvers and the super admin
 * (sync.resolve) see the items and decide them, on the projects they reach.
 * Items are written by the sync and closed only by a decision: never created,
 * edited or deleted by hand.
 */
final class SyncChangePolicy
{
    public function __construct(private readonly StaffAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->allows($user, Permission::SyncResolve);
    }

    public function view(User $user, SyncChange $item): bool
    {
        return $this->viewAny($user)
            && Project::query()->whereKey($item->project_id)->visibleTo($user)->exists();
    }

    /** Whether the user may decide the item; whether it is still open is the decision's own check. */
    public function decide(User $user, SyncChange $item): bool
    {
        return $this->view($user, $item);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, SyncChange $item): bool
    {
        return false;
    }

    public function delete(User $user, SyncChange $item): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, SyncChange $item): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, SyncChange $item): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, SyncChange $item): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }
}
