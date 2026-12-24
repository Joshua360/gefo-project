<?php

namespace App\Modules\MonitoringEvaluation\Models;

use App\Models\User;
use App\Modules\MonitoringEvaluation\Enums\PerformanceRating;
use App\Modules\MonitoringEvaluation\Enums\RiskRating;
use App\Modules\MonitoringEvaluation\Tracking\PirYear;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The ratings in one year's Project Implementation Report. Only
 * Tracking\PirRatings writes these: it checks who may, and records every
 * change in the audit log.
 */
final class PirRating extends Model
{
    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function yearLabel(): string
    {
        return PirYear::label($this->pir_year);
    }

    protected function casts(): array
    {
        return [
            'pir_year' => 'integer',
            'objective_rating' => PerformanceRating::class,
            'progress_rating' => PerformanceRating::class,
            'risk_rating' => RiskRating::class,
        ];
    }
}
