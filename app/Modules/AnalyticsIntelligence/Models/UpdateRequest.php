<?php

namespace App\Modules\AnalyticsIntelligence\Models;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Policies\UpdateRequestPolicy;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request for an update (step 10d): an approver asks the agency staff who
 * reach a flagged project to bring its data up to date by a due date, and
 * one of them marks it done, saying what they updated. Only UpdateRequests
 * writes these. The database keeps every one as it was sent, and once done
 * it never changes.
 *
 * @property string $due_on the due date, "2027-01-09"
 */
#[UsePolicy(UpdateRequestPolicy::class)]
final class UpdateRequest extends Model
{
    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function answeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    /**
     * Requests not marked done yet.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('update_requests.answered_at');
    }

    /**
     * Open requests past their due date.
     *
     * @param  Builder<self>  $query
     * @param  string  $today  the date in Nairobi, "2027-01-10"
     */
    public function scopeOverdue(Builder $query, string $today): void
    {
        $query->whereNull('update_requests.answered_at')->where('update_requests.due_on', '<', $today);
    }

    public function isOpen(): bool
    {
        return $this->answered_at === null;
    }

    /** @param  string  $today  the date in Nairobi, "2027-01-10" */
    public function isOverdue(string $today): bool
    {
        return $this->isOpen() && $this->due_on < $today;
    }

    protected function casts(): array
    {
        return [
            'answered_at' => 'immutable_datetime',
        ];
    }
}
