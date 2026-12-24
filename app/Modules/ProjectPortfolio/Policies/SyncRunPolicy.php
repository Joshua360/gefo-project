<?php

namespace App\Modules\ProjectPortfolio\Policies;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\StaffAccess;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;

/**
 * The GEF sync screen (step 6): clerks, OFP approvers and the super admin see
 * the runs and fetch from GEF; approvers and the super admin also upload
 * GEF's files by hand. Runs are written only by the sync, never edited.
 */
final class SyncRunPolicy
{
    /** Who may see the runs: anyone who may start one or deal with what it found. */
    private const array SYNC_PERMISSIONS = [Permission::SyncFetch, Permission::SyncResolve, Permission::SyncUploadFile];

    public function __construct(private readonly StaffAccess $access) {}

    public function viewAny(User $user): bool
    {
        foreach (self::SYNC_PERMISSIONS as $permission) {
            if ($this->access->allows($user, $permission)) {
                return true;
            }
        }

        return false;
    }

    public function view(User $user, SyncRun $run): bool
    {
        return $this->viewAny($user);
    }

    public function fetch(User $user): bool
    {
        return $this->access->allows($user, Permission::SyncFetch);
    }

    public function retry(User $user, SyncRun $run): bool
    {
        return $run->isRetryable() && $this->fetch($user);
    }

    public function upload(User $user): bool
    {
        return $this->access->allows($user, Permission::SyncUploadFile);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, SyncRun $run): bool
    {
        return false;
    }

    public function delete(User $user, SyncRun $run): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, SyncRun $run): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, SyncRun $run): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, SyncRun $run): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }
}
