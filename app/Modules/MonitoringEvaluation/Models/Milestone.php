<?php

namespace App\Modules\MonitoringEvaluation\Models;

use App\Models\User;
use App\Modules\MonitoringEvaluation\Enums\MilestoneStatus;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A milestone of a project. Only Tracking\Milestones writes these: it checks
 * who may, and records every change in the audit log.
 *
 * Dates are kept as PostgreSQL gives them, "2026-09-30".
 *
 * @property string $planned_on
 * @property string|null $completed_on
 * @property string|null $revised_on
 */
final class Milestone extends Model
{
    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** The date it is due now: the new date of a delayed milestone, otherwise the planned one. */
    public function dueOn(): string
    {
        return $this->revised_on ?? $this->planned_on;
    }

    /** Planned or delayed, and its date has passed. */
    public function isLate(string $today): bool
    {
        return in_array($this->status, [MilestoneStatus::Planned, MilestoneStatus::Delayed], true)
            && $this->dueOn() < $today;
    }

    protected function casts(): array
    {
        return [
            'status' => MilestoneStatus::class,
        ];
    }
}
