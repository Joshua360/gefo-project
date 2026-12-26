<?php

namespace App\Modules\BusinessProcesses\Approvals;

use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Builder;

/**
 * When an item has waited too long for an approver (step 9d, the OFP's
 * default until it confirms): it was sent, or sent again, 5 working days ago
 * or more, and nobody has decided it. The inbox marks it and the digest
 * lists it (TOR F04-001, M09-003).
 */
final readonly class OverdueRule
{
    public const int DEFAULT_WORKING_DAYS = 5;

    public function __construct(
        private WorkingDays $days,
        public int $workingDays = self::DEFAULT_WORKING_DAYS,
    ) {}

    public static function fromConfig(Repository $config, WorkingDays $days): self
    {
        $after = filter_var($config->get('gef_approvals.overdue_after_working_days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 60]]);

        return new self($days, $after === false ? self::DEFAULT_WORKING_DAYS : $after);
    }

    public function isOverdue(ApprovalItem $item, ?DateTimeInterface $now = null): bool
    {
        return in_array($item->status->value, ApprovalStatus::WITH_APPROVERS, true)
            && $item->submitted_at < $this->sentBefore($now ?? CarbonImmutable::now());
    }

    /**
     * Only overdue items.
     *
     * @param  Builder<ApprovalItem>  $items
     */
    public function scope(Builder $items, ?DateTimeInterface $now = null): void
    {
        $items->whereIn('status', ApprovalStatus::WITH_APPROVERS)
            ->where('submitted_at', '<', $this->sentBefore($now ?? CarbonImmutable::now())->utc());
    }

    /** Working days since the item was last sent. */
    public function waited(ApprovalItem $item, ?DateTimeInterface $now = null): int
    {
        return $this->days->between($item->submitted_at, $now ?? CarbonImmutable::now());
    }

    /** Items sent before this moment are overdue now. */
    private function sentBefore(DateTimeInterface $now): CarbonImmutable
    {
        return $this->days->startOfWorkingDaysBack($now, $this->workingDays);
    }
}
