<?php

namespace App\Modules\IdentityAdministration\Users;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\IdentityAdministration\Invitations\StaffInvitations;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Date;

/**
 * Someone leaves (SA1). They can't sign in, their open sessions end at their
 * next click, and an unused invitation stops working. Nothing they did is
 * deleted.
 */
final class DeactivateStaffMember
{
    public function __construct(
        private readonly SuperAdminSafeguard $superAdmins,
        private readonly StaffInvitations $invitations,
        private readonly AuditTrail $audit,
        private readonly ConnectionInterface $db,
    ) {}

    /** @throws StaffManagementRefused */
    public function __invoke(User $actor, User $person): void
    {
        if ($actor->is($person)) {
            throw new StaffManagementRefused('You can’t deactivate your own account.');
        }

        if ($person->isDeactivated()) {
            throw new StaffManagementRefused("{$person->name} is already deactivated.");
        }

        $this->db->transaction(function () use ($person): void {
            $this->superAdmins->ensureAnotherRemains($person);

            $person->forceFill(['deactivated_at' => Date::now()])->save();

            if (! $person->hasJoined()) {
                $this->invitations->withdraw($person);
            }

            $this->audit->record(AuditEvent::Deactivated, $person);
        });
    }
}
