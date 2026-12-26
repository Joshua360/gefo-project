<?php

namespace App\Modules\BusinessProcesses\Policies;

use App\Models\User;
use App\Modules\BusinessProcesses\Models\NoticeDelivery;
use App\Modules\IdentityAdministration\Access\StaffAccess;

/**
 * The record of notices sent (step 9d): who reads the audit log (OFP
 * approvers and the super admin, audit.view) reads it, and may send
 * themselves a test notice. Nobody changes it, here or in the database.
 */
final class NoticeDeliveryPolicy
{
    public function __construct(private readonly StaffAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->canViewAuditLog($user);
    }

    public function view(User $user, NoticeDelivery $delivery): bool
    {
        return $this->access->canViewAuditLog($user);
    }

    /** A test notice to the signed-in person, to check the bell and email work (TOR M09-003). */
    public function sendTest(User $user): bool
    {
        return $this->access->canViewAuditLog($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, NoticeDelivery $delivery): bool
    {
        return false;
    }

    public function delete(User $user, NoticeDelivery $delivery): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, NoticeDelivery $delivery): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, NoticeDelivery $delivery): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, NoticeDelivery $delivery): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }
}
