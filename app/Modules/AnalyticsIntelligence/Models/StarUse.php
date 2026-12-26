<?php

namespace App\Modules\AnalyticsIntelligence\Models;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Star\StarArea;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Support\Usd;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How much of Kenya's STAR allocation a project uses (step 10e, S12), by
 * focal area, agency fees and project preparation grants included, as
 * staff enter it from the project's GEF documents. Zero in every area means
 * the project uses no STAR, such as an LDCF or SCCF project. A project with
 * none of these hasn't had its STAR use entered. Only StarUses writes these.
 */
final class StarUse extends Model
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

    /** The area's STAR use in cents. */
    public function cents(StarArea $area): int
    {
        return Usd::cents((string) $this->getAttribute($area->column()));
    }

    /** The STAR use in every area together, in cents. */
    public function totalCents(): int
    {
        return array_sum(array_map(fn (StarArea $area): int => $this->cents($area), StarArea::cases()));
    }
}
