<?php

namespace App\Modules\ProjectPortfolio\GefSync\Models;

use App\Models\User;
use App\Modules\ProjectPortfolio\GefSync\Enums\ReviewResolution;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeStatus;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Policies\SyncChangePolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A difference a sync found between GEF's files and a project. Pending and
 * conflicting changes are the review queue. The sync writes these; the review
 * queue (GefSync\Review) only closes them, so nothing is mass assignable.
 */
#[UsePolicy(SyncChangePolicy::class)]
final class SyncChange extends Model
{
    /** The longest reason staff can give for a decision. */
    public const int MAX_REASON_LENGTH = 1000;

    /** @return BelongsTo<SyncRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(SyncRun::class, 'sync_run_id');
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * The review queue: changes waiting for someone.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', SyncChangeStatus::OPEN);
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }

    /** Closes the item because a later sync replaced it; nobody decided it. */
    public function supersede(string $why): void
    {
        $this->forceFill([
            'status' => SyncChangeStatus::Resolved,
            'resolution' => ReviewResolution::Superseded,
            'resolved_at' => now(),
            'resolution_reason' => $why,
        ])->save();
    }

    protected function casts(): array
    {
        return [
            'kind' => SyncChangeKind::class,
            'status' => SyncChangeStatus::class,
            'resolution' => ReviewResolution::class,
            'resolved_at' => 'immutable_datetime',
            'old_value' => 'json',
            'new_value' => 'json',
        ];
    }
}
