<?php

namespace App\Modules\IdentityAdministration\Audit;

/**
 * What the audit log records: access (step 5), the GEF sync, its review
 * queue and publishing (step 6), tracking data (step 7) and Approvals
 * (step 9). Later steps add their own events, such as documents.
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
    case ProjectCorrected = 'project_corrected';
    case ProjectAddedByHand = 'project_added_by_hand';
    case ProjectFocalAreasSet = 'project_focal_areas_set';
    case MilestoneAdded = 'milestone_added';
    case MilestoneChanged = 'milestone_changed';
    case MilestoneStatusChanged = 'milestone_status_changed';
    case MilestoneRemoved = 'milestone_removed';
    case DisbursementRecorded = 'disbursement_recorded';
    case DisbursementChanged = 'disbursement_changed';
    case DisbursementRemoved = 'disbursement_removed';
    case PirRatingsRecorded = 'pir_ratings_recorded';
    case PirRatingsChanged = 'pir_ratings_changed';
    case PirRatingsRemoved = 'pir_ratings_removed';
    case IndicatorAdded = 'indicator_added';
    case IndicatorChanged = 'indicator_changed';
    case IndicatorRemoved = 'indicator_removed';
    case IndicatorFigureRecorded = 'indicator_figure_recorded';
    case IndicatorFigureChanged = 'indicator_figure_changed';
    case IndicatorFigureRemoved = 'indicator_figure_removed';
    case CountiesChanged = 'counties_changed';
    case ProgressUpdatePublished = 'progress_update_published';
    case ProgressUpdateTakenOff = 'progress_update_taken_off';
    case ApprovalSubmitted = 'approval_submitted';
    case ApprovalTaken = 'approval_taken';
    case ApprovalPutBack = 'approval_put_back';
    case ApprovalApproved = 'approval_approved';
    case ApprovalReturned = 'approval_returned';
    case ApprovalRejected = 'approval_rejected';
    case ApprovalResubmitted = 'approval_resubmitted';
    case ApprovalWithdrawn = 'approval_withdrawn';
    case UpdateRequested = 'update_requested';
    case UpdateRequestDone = 'update_request_done';
    case StarAllocationSet = 'star_allocation_set';
    case StarUseSet = 'star_use_set';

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
            self::ProjectCorrected => 'Corrected a field GEF publishes, as approved in Approvals',
            self::ProjectAddedByHand => "Added a project missing from GEF's feed",
            self::ProjectFocalAreasSet => 'Changed the focal areas of a project',
            self::MilestoneAdded => 'Added a milestone',
            self::MilestoneChanged => 'Corrected a milestone',
            self::MilestoneStatusChanged => 'Marked a milestone done, delayed, cancelled or planned',
            self::MilestoneRemoved => 'Removed a milestone',
            self::DisbursementRecorded => 'Recorded how much the agency has disbursed',
            self::DisbursementChanged => 'Corrected a disbursement figure',
            self::DisbursementRemoved => 'Removed a disbursement figure',
            self::PirRatingsRecorded => 'Recorded the ratings of a Project Implementation Report',
            self::PirRatingsChanged => 'Corrected the ratings of a Project Implementation Report',
            self::PirRatingsRemoved => 'Removed the ratings of a Project Implementation Report',
            self::IndicatorAdded => 'Added a results indicator',
            self::IndicatorChanged => 'Corrected a results indicator',
            self::IndicatorRemoved => 'Removed a results indicator and its figures',
            self::IndicatorFigureRecorded => 'Recorded a figure for a results indicator',
            self::IndicatorFigureChanged => 'Corrected a figure for a results indicator',
            self::IndicatorFigureRemoved => 'Removed a figure for a results indicator',
            self::CountiesChanged => 'Changed the counties a project works in',
            self::ProgressUpdatePublished => 'Published a progress update, as approved in Approvals',
            self::ProgressUpdateTakenOff => 'Took a progress update off the public site',
            self::ApprovalSubmitted => 'Sent something for approval',
            self::ApprovalTaken => 'Took an item in Approvals to review',
            self::ApprovalPutBack => 'Put an item in Approvals back for another approver',
            self::ApprovalApproved => 'Approved an item in Approvals',
            self::ApprovalReturned => 'Returned an item in Approvals for changes',
            self::ApprovalRejected => 'Rejected an item in Approvals',
            self::ApprovalResubmitted => 'Sent a returned item in Approvals again',
            self::ApprovalWithdrawn => 'Withdrew an item from Approvals',
            self::UpdateRequested => 'Asked the agency staff who reach a project for an update',
            self::UpdateRequestDone => 'Marked a request for an update done',
            self::StarAllocationSet => 'Set Kenya’s STAR allocation for a GEF cycle',
            self::StarUseSet => 'Entered or changed a project’s STAR use',
        };
    }
}
