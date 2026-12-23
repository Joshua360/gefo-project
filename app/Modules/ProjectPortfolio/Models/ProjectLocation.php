<?php

namespace App\Modules\ProjectPortfolio\Models;

use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A place a project works in, from GEF's feed (source iati) or entered by staff. */
#[Fillable(['source', 'name', 'latitude', 'longitude'])]
final class ProjectLocation extends Model
{
    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    protected function casts(): array
    {
        return [
            'source' => ProjectSource::class,
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
        ];
    }
}
