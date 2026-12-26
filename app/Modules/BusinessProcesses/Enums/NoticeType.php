<?php

namespace App\Modules\BusinessProcesses\Enums;

/**
 * The notices the portal sends (step 9d, TOR M09-003, M09-008), with who gets
 * them (user journeys, "Notifications"): approvers hear in the panel when
 * something is sent or sent again, and by email in the daily digest; the
 * people who sent an item hear in the panel and by email when it is decided.
 */
enum NoticeType: string
{
    case ApprovalSubmitted = 'approval_submitted';
    case ApprovalResubmitted = 'approval_resubmitted';
    case ApprovalApproved = 'approval_approved';
    case ApprovalReturned = 'approval_returned';
    case ApprovalRejected = 'approval_rejected';
    case ApprovalsDigest = 'approvals_digest';
    case Test = 'test';

    /** The approvers' weekly email about risk flags (F05, step 10c). */
    case RiskDigest = 'risk_digest';

    /** To the agency staff who reach a project: an approver asks for an update (F05, step 10d). */
    case UpdateRequested = 'update_requested';

    /** To the approver who asked: the request was marked done (F05, step 10d). */
    case UpdateRequestDone = 'update_request_done';

    public function label(): string
    {
        return match ($this) {
            self::ApprovalSubmitted => 'Sent for approval',
            self::ApprovalResubmitted => 'Sent again',
            self::ApprovalApproved => 'Approved',
            self::ApprovalReturned => 'Returned for changes',
            self::ApprovalRejected => 'Rejected',
            self::ApprovalsDigest => 'Daily digest',
            self::Test => 'Test notice',
            self::RiskDigest => 'Weekly risk summary',
            self::UpdateRequested => 'Update requested',
            self::UpdateRequestDone => 'Update done',
        };
    }

    /** The approval step this notice tells people about, if any. */
    public static function forStep(ApprovalStep $step): ?self
    {
        return match ($step) {
            ApprovalStep::Submitted => self::ApprovalSubmitted,
            ApprovalStep::Resubmitted => self::ApprovalResubmitted,
            ApprovalStep::Approved => self::ApprovalApproved,
            ApprovalStep::Returned => self::ApprovalReturned,
            ApprovalStep::Rejected => self::ApprovalRejected,
            ApprovalStep::Taken, ApprovalStep::PutBack, ApprovalStep::Withdrawn => null,
        };
    }

    /** Whether it goes to the approvers, rather than to the people who sent the item. */
    public function isForApprovers(): bool
    {
        return in_array($this, [self::ApprovalSubmitted, self::ApprovalResubmitted, self::ApprovalsDigest, self::RiskDigest, self::UpdateRequestDone], true);
    }

    /** The button in the bell and the email. */
    public function actionLabel(): string
    {
        return match ($this) {
            self::ApprovalsDigest => 'Open Approvals',
            self::Test => 'Open the portal',
            self::RiskDigest => 'Open the dashboard',
            self::UpdateRequested, self::UpdateRequestDone => 'Open the project',
            default => 'Open the item',
        };
    }

    /** For the bell: a colour Filament knows. */
    public function color(): string
    {
        return match ($this) {
            self::ApprovalApproved => 'success',
            self::ApprovalReturned => 'warning',
            self::ApprovalRejected => 'danger',
            self::RiskDigest => 'warning',
            self::UpdateRequested => 'warning',
            self::UpdateRequestDone => 'success',
            default => 'info',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::ApprovalApproved => 'heroicon-o-check-circle',
            self::ApprovalReturned => 'heroicon-o-arrow-uturn-left',
            self::ApprovalRejected => 'heroicon-o-x-circle',
            self::RiskDigest => 'heroicon-o-flag',
            self::UpdateRequested => 'heroicon-o-clipboard-document-list',
            self::UpdateRequestDone => 'heroicon-o-clipboard-document-check',
            default => 'heroicon-o-inbox-arrow-down',
        };
    }
}
