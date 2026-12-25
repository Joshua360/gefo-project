<?php

namespace App\Modules\MonitoringEvaluation\Models;

use App\Models\User;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An indicator's actual on a date, as the agency reports it, with a note on
 * where it comes from. Only Tracking\IndicatorFigures writes these: it checks
 * who may, and records every change in the audit log.
 *
 * @property string $as_of as PostgreSQL gives a date: "2026-06-30"
 * @property string $value decimal, such as "1200.0000"
 */
final class IndicatorFigure extends Model
{
    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Indicator, $this> */
    public function indicator(): BelongsTo
    {
        return $this->belongsTo(Indicator::class);
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    protected function casts(): array
    {
        return [
            'value' => 'decimal:4',
        ];
    }
}
