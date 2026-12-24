<?php

namespace App\Modules\IdentityAdministration\Users;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;

/** Someone comes back. They sign in as before, or need a new invitation if they never joined. */
final class ReactivateStaffMember
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @return bool whether they still need an invitation
     *
     * @throws StaffManagementRefused
     */
    public function __invoke(User $person): bool
    {
        if (! $person->isDeactivated()) {
            throw new StaffManagementRefused("{$person->name} is already active.");
        }

        $person->forceFill(['deactivated_at' => null])->save();
        $this->audit->record(AuditEvent::Reactivated, $person);

        return ! $person->hasJoined();
    }
}
