<?php

namespace App\Modules\IdentityAdministration\Audit;

/**
 * What the audit log records about access (step 5). Later steps add their own
 * events: sync runs and reviews, tracking data, documents and approvals.
 */
enum AuditEvent: string
{
    case SignedIn = 'signed_in';
    case SignInFailed = 'sign_in_failed';
    case SignInPaused = 'sign_in_paused';
    case SignedOut = 'signed_out';
    case SignedOutIdle = 'signed_out_idle';
    case SignedOutDeactivated = 'signed_out_deactivated';
    case TwoFactorSetUp = 'two_factor_set_up';
    case TwoFactorRemoved = 'two_factor_removed';
    case RecoveryCodeUsed = 'recovery_code_used';
    case RecoveryCodesRegenerated = 'recovery_codes_regenerated';
    case PasswordResetRequested = 'password_reset_requested';
    case PasswordReset = 'password_reset';
    case PasswordChanged = 'password_changed';
    case InvitationSent = 'invitation_sent';
    case InvitationAccepted = 'invitation_accepted';
    case InvitationResent = 'invitation_resent';
    case InvitationRequested = 'invitation_requested';
    case SignedOutRevoked = 'signed_out_revoked';
    case AccessChanged = 'access_changed';
    case TwoFactorReset = 'two_factor_reset';
    case Deactivated = 'deactivated';
    case Reactivated = 'reactivated';
    case AuditLogExported = 'audit_log_exported';

    /** All access events share one log, so the Audit log screen can filter on it. */
    public const string LOG_NAME = 'access';

    public function description(): string
    {
        return match ($this) {
            self::SignedIn => 'Signed in',
            self::SignInFailed => 'Sign-in failed',
            self::SignInPaused => 'Sign-in paused after 10 failures in 15 minutes',
            self::SignedOut => 'Signed out',
            self::SignedOutIdle => 'Signed out after a period without activity',
            self::SignedOutDeactivated => 'Signed out because the account is deactivated',
            self::TwoFactorSetUp => 'Set up two-factor',
            self::TwoFactorRemoved => 'Removed two-factor',
            self::RecoveryCodeUsed => 'Used a recovery code',
            self::RecoveryCodesRegenerated => 'Made new recovery codes',
            self::PasswordResetRequested => 'Asked for a password reset link',
            self::PasswordReset => 'Reset the password with an emailed link',
            self::PasswordChanged => 'Changed the password',
            self::InvitationSent => 'Sent an invitation',
            self::InvitationAccepted => 'Accepted the invitation and set a password',
            self::InvitationResent => 'Sent a new invitation, replacing the earlier link',
            self::InvitationRequested => 'Asked for a new invitation after the link expired',
            self::SignedOutRevoked => 'Signed out because the super admin ended the sessions',
            self::AccessChanged => 'Changed the role or project access',
            self::TwoFactorReset => 'Reset two-factor for the account',
            self::Deactivated => 'Deactivated the account',
            self::Reactivated => 'Reactivated the account',
            self::AuditLogExported => 'Downloaded the audit log as CSV',
        };
    }
}
