<?php

namespace App\Modules\ProjectPortfolio\GefSync\Models;

use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeStatus;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A difference a sync found between GEF's files and a project. Pending and
 * conflicting changes are the review queue. Only the sync writes these.
 */
final class SyncChange extends Model
{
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

    protected function casts(): array
    {
        return [
            'kind' => SyncChangeKind::class,
            'status' => SyncChangeStatus::class,
            'old_value' => 'json',
            'new_value' => 'json',
        ];
    }
}
