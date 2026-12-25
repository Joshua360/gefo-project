<?php

namespace App\Modules\MonitoringEvaluation\Models;

use App\Models\User;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\MonitoringEvaluation\Enums\ProgressStatus;
use App\Modules\MonitoringEvaluation\Progress\ReportingPeriod;
use App\Modules\ProjectPortfolio\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A progress update as an approver approved it (step 9c): what the public
 * project page shows under Progress, when it is the latest. Only
 * Progress\ProgressUpdates writes these, from an approved item in Approvals,
 * so nothing is mass assignable; a database trigger keeps what it says from
 * changing.
 *
 * Dates are kept as PostgreSQL gives them, "2026-06-30".
 *
 * @property int $id
 * @property int $project_id
 * @property int $approval_item_id
 * @property string $period_start
 * @property string $period_end
 * @property ProgressStatus|null $status
 * @property string $summary
 * @property list<string> $milestones
 * @property int $written_by
 * @property int $approved_by
 * @property CarbonImmutable $approved_at
 * @property CarbonImmutable|null $taken_off_at
 * @property int|null $taken_off_by
 * @property string|null $taken_off_reason
 * @property-read Project $project
 * @property-read User $writer
 * @property-read User $approver
 * @property-read User|null $takenOffBy
 */
final class ProgressUpdate extends Model
{
    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<ApprovalItem, $this> */
    public function approvalItem(): BelongsTo
    {
        return $this->belongsTo(ApprovalItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'written_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function takenOffBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_off_by');
    }

    /**
     * Updates nobody took off the public site.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOnPublicSite(Builder $query): void
    {
        $query->whereNull('taken_off_at');
    }

    /**
     * The update with the latest period first; of two for the same period,
     * the one approved last.
     *
     * @param  Builder<self>  $query
     */
    public function scopeLatestFirst(Builder $query): void
    {
        $query->orderByDesc('period_end')->orderByDesc('id');
    }

    public function isOnPublicSite(): bool
    {
        return $this->taken_off_at === null;
    }

    /** The period in words, such as "January to June 2026". */
    public function period(): string
    {
        return ReportingPeriod::describe($this->period_start, $this->period_end);
    }

    protected function casts(): array
    {
        return [
            'status' => ProgressStatus::class,
            'milestones' => 'array',
            'approved_at' => 'immutable_datetime',
            'taken_off_at' => 'immutable_datetime',
        ];
    }
}
