<?php

namespace App\Modules\BusinessProcesses\Enums;

/**
 * Where an item in Approvals is (step 9, TOR M09-001). It moves only as
 * Approvals allows, and a database trigger refuses any other move:
 *
 *   submitted → in review → approved, returned or rejected
 *   in review → submitted (put back for another approver)
 *   returned  → submitted (fixed and sent again)
 *   submitted or returned → withdrawn
 *
 * Approved, rejected and withdrawn are final.
 */
enum ApprovalStatus: string
{
    case Submitted = 'submitted';
    case InReview = 'in_review';
    case Returned = 'returned';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    /** Not decided yet: at most one such item per thing to approve. */
    public const array ACTIVE = ['submitted', 'in_review', 'returned'];

    /** Waiting for an approver. */
    public const array WITH_APPROVERS = ['submitted', 'in_review'];

    /** Decided for good. */
    public const array FINAL = ['approved', 'rejected', 'withdrawn'];

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Waiting for an approver',
            self::InReview => 'In review',
            self::Returned => 'Returned for changes',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::Withdrawn => 'Withdrawn',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Submitted => 'warning',
            self::InReview => 'info',
            self::Returned => 'danger',
            self::Approved => 'success',
            self::Rejected, self::Withdrawn => 'gray',
        };
    }

    public function isActive(): bool
    {
        return in_array($this->value, self::ACTIVE, true);
    }
}
