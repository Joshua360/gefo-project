<?php

namespace App\Modules\AnalyticsIntelligence\Models;

use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A risk flag on a project (step 10c): raised when a rule found the risk,
 * and cleared when it no longer did, with the reason each time. Only
 * RiskFlagUpdater writes these, and nobody dismisses one (S9). The database
 * keeps the history: a flag is never deleted, and once cleared never
 * changes.
 *
 * @property string $rule a RiskRule key
 */
final class RiskFlag extends Model
{
    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Flags not cleared yet.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('risk_flags.cleared_at');
    }

    public function isOpen(): bool
    {
        return $this->cleared_at === null;
    }

    protected function casts(): array
    {
        return [
            'raised_at' => 'immutable_datetime',
            'checked_at' => 'immutable_datetime',
            'cleared_at' => 'immutable_datetime',
        ];
    }
}
