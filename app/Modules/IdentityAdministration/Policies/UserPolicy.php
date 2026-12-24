<?php

namespace App\Modules\IdentityAdministration\Policies;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\StaffAccess;

/**
 * The Users screen (UJ9): only the super admin, active and with two-factor,
 * manages accounts, and nobody manages their own. Accounts are never deleted:
 * they are deactivated, so the audit log keeps who did what.
 *
 * The actions in App\Modules\IdentityAdministration\Users check the same
 * rules again, so a refused button can't be reached another way.
 */
final class UserPolicy
{
    public function __construct(private readonly StaffAccess $access) {}

    public function viewAny(User $actor): bool
    {
        return $this->access->canManageUsers($actor);
    }

    public function view(User $actor, User $person): bool
    {
        return $this->access->canManageUsers($actor);
    }

    /** Inviting someone. */
    public function create(User $actor): bool
    {
        return $this->access->canManageUsers($actor);
    }

    /** Role and access change through changeAccess, never a general edit. */
    public function update(User $actor, User $person): bool
    {
        return false;
    }

    public function changeAccess(User $actor, User $person): bool
    {
        return $this->managesSomeoneElse($actor, $person) && ! $person->isDeactivated();
    }

    public function resendInvitation(User $actor, User $person): bool
    {
        return $this->access->canManageUsers($actor) && ! $person->hasJoined() && ! $person->isDeactivated();
    }

    public function resetTwoFactor(User $actor, User $person): bool
    {
        return $this->managesSomeoneElse($actor, $person) && $person->hasTwoFactor();
    }

    public function deactivate(User $actor, User $person): bool
    {
        return $this->managesSomeoneElse($actor, $person) && ! $person->isDeactivated();
    }

    public function reactivate(User $actor, User $person): bool
    {
        return $this->managesSomeoneElse($actor, $person) && $person->isDeactivated();
    }

    public function delete(User $actor, User $person): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }

    public function forceDelete(User $actor, User $person): bool
    {
        return false;
    }

    public function forceDeleteAny(User $actor): bool
    {
        return false;
    }

    public function restore(User $actor, User $person): bool
    {
        return false;
    }

    public function restoreAny(User $actor): bool
    {
        return false;
    }

    public function replicate(User $actor, User $person): bool
    {
        return false;
    }

    public function reorder(User $actor): bool
    {
        return false;
    }

    private function managesSomeoneElse(User $actor, User $person): bool
    {
        return $this->access->canManageUsers($actor) && ! $actor->is($person);
    }
}
