<?php

namespace App\Modules\ProjectPortfolio\GefSync\Models;

use App\Modules\ProjectPortfolio\GefSync\Enums\FeedOrigin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One of GEF's files as a sync run fetched it. Only the sync writes these.
 *
 * @property list<string>|null $gef_project_ids
 */
final class SyncRunFile extends Model
{
    /** @return BelongsTo<SyncRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(SyncRun::class, 'sync_run_id');
    }

    protected function casts(): array
    {
        return [
            'origin' => FeedOrigin::class,
            'not_modified' => 'boolean',
            'generated_at' => 'immutable_datetime',
            'gef_project_ids' => 'array',
            'reader_version' => 'integer',
        ];
    }
}
