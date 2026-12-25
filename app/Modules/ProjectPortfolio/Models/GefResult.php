<?php

namespace App\Modules\ProjectPortfolio\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A result GEF lists for a project, as its files give it: for GEF's newer
 * projects, a GEF core indicator with its target and GEF's actual, for the
 * whole project. A value GEF doesn't give is null. Only the GEF sync writes
 * these.
 *
 * @property string|null $period_start as PostgreSQL gives a date: "2023-07-01"
 * @property string|null $period_end
 */
final class GefResult extends Model
{
    public const UPDATED_AT = null;

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * By indicator, then unit and period.
     *
     * @param  Builder<self>  $query
     */
    public function scopeInOrder(Builder $query): void
    {
        $query->orderBy('indicator')->orderBy('unit')->orderBy('period_start')->orderBy('id');
    }

    /**
     * Its values in the order FeedResult::values gives them.
     *
     * @return list<string|null>
     */
    public function values(): array
    {
        return [$this->indicator, $this->unit, $this->period_start, $this->period_end, $this->target, $this->actual];
    }

    protected function casts(): array
    {
        return [
            'target' => 'decimal:4',
            'actual' => 'decimal:4',
        ];
    }
}
