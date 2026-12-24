<?php

namespace App\Modules\IdentityAdministration\Users;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\StaffSessions;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\IdentityAdministration\Notifications\TwoFactorWasReset;
use Illuminate\Database\ConnectionInterface;

/**
 * For someone who lost their phone and their recovery codes (SA2), after the
 * super admin has checked who they are. Clears the authenticator and the
 * recovery codes and ends every session they have open, so nobody holding one
 * of those sessions can set up a new authenticator. They set it up again at
 * their next sign-in, and get an email.
 */
final class ResetTwoFactor
{
    public function __construct(
        private readonly StaffSessions $sessions,
        private readonly AuditTrail $audit,
        private readonly ConnectionInterface $db,
    ) {}

    /** @throws StaffManagementRefused */
    public function __invoke(User $actor, User $person): void
    {
        if ($actor->is($person)) {
            throw new StaffManagementRefused('To change your own two-factor, use your profile.');
        }

        if (! $person->hasTwoFactor()) {
            throw new StaffManagementRefused("{$person->name} hasn’t set up two-factor, so there is nothing to reset.");
        }

        $this->db->transaction(function () use ($person): void {
            // Quietly, so the two-factor observer doesn't also record it as
            // removed by the person themselves.
            $person->forceFill([
                'app_authentication_secret' => null,
                'app_authentication_recovery_codes' => null,
            ])->saveQuietly();

            $this->sessions->revokeAll($person);
            $this->audit->record(AuditEvent::TwoFactorReset, $person);
        });

        TwoFactorWasReset::sendTo($person);
    }
}
