<?php

namespace App\Modules\IdentityAdministration\Policies;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\StaffAccess;
use Spatie\Activitylog\Models\Activity;

/**
 * The Audit log screen: OFP approvers and the super admin (audit.view) read
 * and download it. Nobody changes it, here or in the database.
 */
final class AuditLogPolicy
{
    public function __construct(private readonly StaffAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->canViewAuditLog($user);
    }

    public function view(User $user, Activity $entry): bool
    {
        return $this->access->canViewAuditLog($user);
    }

    public function export(User $user): bool
    {
        return $this->access->canViewAuditLog($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Activity $entry): bool
    {
        return false;
    }

    public function delete(User $user, Activity $entry): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Activity $entry): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Activity $entry): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, Activity $entry): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }
}
