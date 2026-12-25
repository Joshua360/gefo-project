<?php

namespace App\Modules\IdentityAdministration\Users;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\EmailAddress;
use App\Modules\IdentityAdministration\Invitations\InvitationNotSent;
use App\Modules\IdentityAdministration\Invitations\StaffInvitations;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * The super admin invites someone, with their role and access (UJ9, ST1). The
 * account exists only once the invitation email has gone.
 */
final class InviteStaffMember
{
    public function __construct(
        private readonly StaffInvitations $invitations,
        private readonly ConnectionInterface $db,
    ) {}

    /** @throws StaffManagementRefused */
    public function __invoke(string $name, string $email, StaffAccessGrant $grant): void
    {
        $name = trim($name);
        $email = EmailAddress::normalise($email);

        if ($name === '' || mb_strlen($name) > 255) {
            throw new StaffManagementRefused("Enter the person's full name.");
        }

        if (mb_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new StaffManagementRefused('Enter a valid email address.');
        }

        try {
            $this->db->transaction(function () use ($name, $email, $grant): void {
                $existing = User::query()->where('email', $email)->first();

                if ($existing !== null) {
                    throw new StaffManagementRefused($existing->hasJoined()
                        ? "{$email} already has an account."
                        : "{$email} has been invited already. Use “Send a new invitation” on their row.");
                }

                $user = new User(['name' => $name, 'email' => $email]);
                $user->save();
                $grant->applyTo($user);

                $this->invitations->invite($user, AccessSnapshot::of($user));
            });
        } catch (InvitationNotSent $notSent) {
            throw new StaffManagementRefused($notSent->getMessage(), previous: $notSent);
        } catch (UniqueConstraintViolationException) {
            throw new StaffManagementRefused("{$email} has been invited already. Use “Send a new invitation” on their row.");
        }
    }
}
