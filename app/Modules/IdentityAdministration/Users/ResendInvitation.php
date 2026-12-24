<?php

namespace App\Modules\IdentityAdministration\Users;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Invitations\StaffInvitations;

/** A new invitation link for someone who hasn't joined. The old link stops working. */
final class ResendInvitation
{
    public function __construct(private readonly StaffInvitations $invitations) {}

    /**
     * @return string|null the link to pass on privately, when this server can't email it
     *
     * @throws StaffManagementRefused
     */
    public function __invoke(User $invitee): ?string
    {
        if ($invitee->hasJoined()) {
            throw new StaffManagementRefused("{$invitee->name} has already joined.");
        }

        if ($invitee->isDeactivated()) {
            throw new StaffManagementRefused("Reactivate {$invitee->name} first.");
        }

        return $this->invitations->invite(
            $invitee,
            AccessSnapshot::of($invitee),
            showLink: ! $this->invitations->canEmail(),
            event: AuditEvent::InvitationResent,
        );
    }
}
