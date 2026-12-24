<?php

namespace App\Modules\IdentityAdministration\Users;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\EmailAddress;
use App\Modules\IdentityAdministration\Invitations\StaffInvitations;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;

/** The super admin invites someone, with their role and access (UJ9, ST1). */
final class InviteStaffMember
{
    public function __construct(
        private readonly StaffInvitations $invitations,
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * @return string|null the link to pass on privately, when this server can't email it
     *
     * @throws StaffManagementRefused
     */
    public function __invoke(string $name, string $email, StaffAccessGrant $grant): ?string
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
            return $this->db->transaction(function () use ($name, $email, $grant): ?string {
                $existing = User::query()->where('email', $email)->first();

                if ($existing !== null) {
                    throw new StaffManagementRefused($existing->hasJoined()
                        ? "{$email} already has an account."
                        : "{$email} has been invited already. Use “Send a new invitation” on their row.");
                }

                $user = new User(['name' => $name, 'email' => $email]);
                $user->save();
                $grant->applyTo($user);

                return $this->invitations->invite($user, AccessSnapshot::of($user), showLink: ! $this->invitations->canEmail());
            });
        } catch (UniqueConstraintViolationException) {
            throw new StaffManagementRefused("{$email} has been invited already. Use “Send a new invitation” on their row.");
        }
    }
}
