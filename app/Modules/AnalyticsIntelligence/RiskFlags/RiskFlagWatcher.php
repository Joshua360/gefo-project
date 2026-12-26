<?php

namespace App\Modules\AnalyticsIntelligence\RiskFlags;

use Illuminate\Database\DatabaseManager;
use Throwable;

/**
 * Rechecks a project's flags when its data changes (step 10c): its
 * milestones, disbursement figures, PIR ratings, or its own stage, dates or
 * grant. The check runs once the change is committed, for every project
 * changed in the transaction, so a change that is rolled back checks
 * nothing. A failed check is reported, never thrown: the change stands, and
 * the nightly check catches up.
 */
final class RiskFlagWatcher
{
    /** @var array<int, true> the projects changed since the last check */
    private array $pending = [];

    public function __construct(
        private readonly RiskFlagUpdater $updater,
        private readonly DatabaseManager $db,
    ) {}

    public function projectChanged(int $projectId): void
    {
        $this->pending[$projectId] = true;

        // One callback per change; the first after the commit checks them all.
        $this->db->connection()->afterCommit(fn () => $this->flush());
    }

    public function flush(): void
    {
        if ($this->pending === []) {
            return;
        }

        $projectIds = array_keys($this->pending);
        $this->pending = [];

        try {
            $this->updater->recalculate($projectIds);
        } catch (Throwable $failure) {
            report($failure);
        }
    }
}
