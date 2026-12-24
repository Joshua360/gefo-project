<?php

namespace App\Modules\MonitoringEvaluation\Models;

use App\Models\User;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How much of the GEF grant the agency says it had disbursed, in total, by a
 * date. Only Tracking\ReportedDisbursements writes these: it checks who may,
 * and records every change in the audit log.
 *
 * @property string $as_of as PostgreSQL gives a date: "2026-09-30"
 */
final class ReportedDisbursement extends Model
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

    protected function casts(): array
    {
        return [
            'cumulative_usd' => 'decimal:2',
        ];
    }
}
