<?php

namespace App\Modules\IdentityAdministration\Users;

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Role;

/**
 * The portal always keeps an active super admin who has joined: nobody can
 * deactivate the last one or take their role away (step 5).
 *
 * Call it inside the transaction that makes the change. It locks every active
 * super admin, so two super admins removing each other at the same moment
 * can't both succeed: the second waits, then sees the first's change.
 */
final class SuperAdminSafeguard
{
    /** @throws StaffManagementRefused */
    public function ensureAnotherRemains(User $leaving): void
    {
        if (! $leaving->hasRole(Role::SuperAdmin->value)) {
            return;
        }

        $active = User::query()
            ->role(Role::SuperAdmin->value)
            ->whereNull('users.deactivated_at')
            ->whereNotNull('users.password')
            ->orderBy('users.id')
            ->lockForUpdate()
            ->pluck('users.id');

        if ($active->reject(fn (mixed $id): bool => $id === $leaving->getKey())->isEmpty()) {
            throw new StaffManagementRefused("{$leaving->name} is the only active super admin. Make someone else super admin first.");
        }
    }
}
