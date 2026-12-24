<?php

namespace App\Modules\IdentityAdministration\Users;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use Illuminate\Database\ConnectionInterface;

/**
 * Changes someone's role and project access. It takes effect at their next
 * click, since every request reads the role again. The audit log keeps the
 * old and new values.
 */
final class ChangeStaffAccess
{
    public function __construct(
        private readonly SuperAdminSafeguard $superAdmins,
        private readonly AuditTrail $audit,
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * @return bool whether anything changed
     *
     * @throws StaffManagementRefused
     */
    public function __invoke(User $actor, User $person, StaffAccessGrant $grant): bool
    {
        if ($actor->is($person)) {
            throw new StaffManagementRefused('You can’t change your own role or access. Ask another super admin.');
        }

        if ($person->isDeactivated()) {
            throw new StaffManagementRefused("Reactivate {$person->name} first.");
        }

        return $this->db->transaction(function () use ($person, $grant): bool {
            $before = AccessSnapshot::of($person);

            if ($before['role'] !== $grant->role->value) {
                $this->superAdmins->ensureAnotherRemains($person);
            }

            $grant->applyTo($person);
            $after = AccessSnapshot::of($person);

            if ($after === $before) {
                return false;
            }

            $this->audit->record(AuditEvent::AccessChanged, $person, ['before' => $before, 'after' => $after]);

            return true;
        });
    }
}
