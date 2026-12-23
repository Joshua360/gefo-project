<?php

namespace App\Modules\ProjectPortfolio\GefSync\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A GEF file an approver uploaded for a run, because GEF's host and IATI's
 * copy were both down. Only the sync writes these, so nothing is mass
 * assignable; the content is hidden from arrays and JSON.
 */
final class SyncUpload extends Model
{
    /** @var list<string> */
    protected $hidden = ['content'];

    /** @return BelongsTo<SyncRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(SyncRun::class, 'sync_run_id');
    }
}
