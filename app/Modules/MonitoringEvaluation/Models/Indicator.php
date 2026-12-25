<?php

namespace App\Modules\MonitoringEvaluation\Models;

use App\Models\User;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Support\Quantity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Something a project measures, as staff track it: a name, a unit, and the
 * baseline and target where known. Only Tracking\Indicators writes these: it
 * checks who may, and records every change in the audit log.
 *
 * @property string|null $baseline decimal, such as "19000.0000"
 * @property string|null $target
 * @property string|null $target_date as PostgreSQL gives a date: "2027-03-30"
 */
final class Indicator extends Model
{
    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return HasMany<IndicatorFigure, $this> */
    public function figures(): HasMany
    {
        return $this->hasMany(IndicatorFigure::class);
    }

    /**
     * The figure with the latest date.
     *
     * @return HasOne<IndicatorFigure, $this>
     */
    public function latestFigure(): HasOne
    {
        return $this->hasOne(IndicatorFigure::class)->ofMany('as_of', 'max');
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** How far a figure has come towards the target: "62.5%", or null. */
    public function progress(?string $value): ?string
    {
        return Quantity::progress($this->baseline, $this->target, $value);
    }

    /**
     * What is missing, as the table flags it (M07-005): an indicator without a
     * target, or without a figure yet.
     *
     * @return list<string>
     */
    public function gaps(?IndicatorFigure $latest): array
    {
        return array_values(array_filter([
            $this->target === null ? 'No target' : null,
            $latest === null ? 'No figure yet' : null,
        ]));
    }

    protected function casts(): array
    {
        return [
            'baseline' => 'decimal:4',
            'target' => 'decimal:4',
        ];
    }
}
