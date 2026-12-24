<?php

namespace App\Modules\IdentityAdministration\Audit;

/**
 * What the audit log records: access (step 5), and the GEF sync and its
 * review queue (step 6).
 * Later steps add their own events: tracking data, documents and approvals.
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
    case GefFetchRequested = 'gef_fetch_requested';
    case GefFilesUploaded = 'gef_files_uploaded';
    case GefValueAccepted = 'gef_value_accepted';
    case GefValueKept = 'gef_value_kept';
    case GefProjectConfirmed = 'gef_project_confirmed';
    case GefAgencyLinked = 'gef_agency_linked';
    case GefAgencyAdded = 'gef_agency_added';
    case GefLeftFeedAcknowledged = 'gef_left_feed_acknowledged';
    case GefProjectMerged = 'gef_project_merged';
    case ProjectPublished = 'project_published';
    case ProjectUnpublished = 'project_unpublished';

    /**
     * Every event shares one log, so the Audit log screen can filter on it.
     * The name dates from step 5, when the log held only access events.
     */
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
            self::GefFetchRequested => 'Asked for the latest data from GEF',
            self::GefFilesUploaded => "Uploaded GEF's files by hand",
            self::GefValueAccepted => "Accepted GEF's value in the review queue",
            self::GefValueKept => "Kept the portal's value over GEF's in the review queue",
            self::GefProjectConfirmed => 'Confirmed a new project from GEF',
            self::GefAgencyLinked => 'Linked an agency GEF names to one the portal knows',
            self::GefAgencyAdded => 'Added an agency GEF names',
            self::GefLeftFeedAcknowledged => "Acknowledged that a project left GEF's feed",
            self::GefProjectMerged => "Merged a project entered by hand with GEF's record",
            self::ProjectPublished => 'Published a project on the public site',
            self::ProjectUnpublished => 'Took a project off the public site',
        };
    }
}
