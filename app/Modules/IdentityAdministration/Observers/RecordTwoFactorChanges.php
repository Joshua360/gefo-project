<?php

namespace App\Modules\IdentityAdministration\Observers;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;

/**
 * Filament's two-factor screens save the secret and recovery codes through the
 * User model without firing events, so the audit entries come from the saved
 * changes. Setting up saves the secret, then the codes; removing clears both.
 */
final class RecordTwoFactorChanges
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function updated(User $user): void
    {
        if ($user->wasChanged('app_authentication_secret')) {
            $this->audit->record($user->hasTwoFactor() ? AuditEvent::TwoFactorSetUp : AuditEvent::TwoFactorRemoved, $user);

            return;
        }

        if (! $user->wasChanged('app_authentication_recovery_codes')) {
            return;
        }

        $before = $user->getOriginal('app_authentication_recovery_codes');
        $after = $user->getAppAuthenticationRecoveryCodes();

        // Codes appearing or disappearing with the secret belong to setting
        // two-factor up or removing it, which is recorded above.
        if (! is_array($before) || ! is_array($after)) {
            return;
        }

        if (count($after) === count($before) - 1) {
            $this->audit->record(AuditEvent::RecoveryCodeUsed, $user, ['recovery_codes_left' => count($after)]);

            return;
        }

        $this->audit->record(AuditEvent::RecoveryCodesRegenerated, $user);
    }
}
