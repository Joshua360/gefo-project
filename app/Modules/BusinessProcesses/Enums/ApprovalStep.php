<?php

namespace App\Modules\BusinessProcesses\Enums;

use App\Modules\IdentityAdministration\Audit\AuditEvent;

/**
 * One step in an item's history (TOR M09-002, M09-007): who did what, when,
 * and why. The history is append-only, and the audit log records the same.
 */
enum ApprovalStep: string
{
    case Submitted = 'submitted';
    case Taken = 'taken';
    case PutBack = 'put_back';
    case Approved = 'approved';
    case Returned = 'returned';
    case Rejected = 'rejected';
    case Resubmitted = 'resubmitted';
    case Withdrawn = 'withdrawn';

    /** Steps that need a reason, so the submitter knows what to change. */
    public const array NEED_A_REASON = ['returned', 'rejected'];

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Sent for approval',
            self::Taken => 'Took it to review',
            self::PutBack => 'Put it back for another approver',
            self::Approved => 'Approved and published',
            self::Returned => 'Returned it for changes',
            self::Rejected => 'Rejected it',
            self::Resubmitted => 'Sent it again',
            self::Withdrawn => 'Withdrew it',
        };
    }

    public function auditEvent(): AuditEvent
    {
        return match ($this) {
            self::Submitted => AuditEvent::ApprovalSubmitted,
            self::Taken => AuditEvent::ApprovalTaken,
            self::PutBack => AuditEvent::ApprovalPutBack,
            self::Approved => AuditEvent::ApprovalApproved,
            self::Returned => AuditEvent::ApprovalReturned,
            self::Rejected => AuditEvent::ApprovalRejected,
            self::Resubmitted => AuditEvent::ApprovalResubmitted,
            self::Withdrawn => AuditEvent::ApprovalWithdrawn,
        };
    }
}
