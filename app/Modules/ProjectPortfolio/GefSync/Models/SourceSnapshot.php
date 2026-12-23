<?php

namespace App\Modules\ProjectPortfolio\GefSync\Models;

use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The raw IATI activity behind a project, kept each time it changes. Never updated. */
final class SourceSnapshot extends Model
{
    public const null UPDATED_AT = null;

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
        ];
    }
}
