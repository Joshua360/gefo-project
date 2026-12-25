<?php

namespace App\Modules\IdentityAdministration\Users;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Invitations\InvitationNotSent;
use App\Modules\IdentityAdministration\Invitations\StaffInvitations;

/**
 * Emails a new invitation link to someone who hasn't joined. The old link
 * stops working, unless the email can't be sent.
 */
final class ResendInvitation
{
    public function __construct(private readonly StaffInvitations $invitations) {}

    /** @throws StaffManagementRefused */
    public function __invoke(User $invitee): void
    {
        if ($invitee->hasJoined()) {
            throw new StaffManagementRefused("{$invitee->name} has already joined.");
        }

        if ($invitee->isDeactivated()) {
            throw new StaffManagementRefused("Reactivate {$invitee->name} first.");
        }

        try {
            $this->invitations->invite($invitee, AccessSnapshot::of($invitee), AuditEvent::InvitationResent);
        } catch (InvitationNotSent $notSent) {
            throw new StaffManagementRefused($notSent->getMessage(), previous: $notSent);
        }
    }
}
