<?php

namespace App\Modules\AnalyticsIntelligence\Models;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Star\StarArea;
use App\Modules\IdentityAdministration\Audit\NamedInAuditLog;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Support\Usd;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kenya's STAR allocation for one GEF cycle (step 10e), by focal area, as
 * the OFP enters it. An area left empty isn't entered yet. Only
 * StarAllocations writes these.
 */
final class StarAllocation extends Model implements NamedInAuditLog
{
    /** @return BelongsTo<Cycle, $this> */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(Cycle::class);
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function auditName(): string
    {
        return 'STAR allocation, '.($this->cycle->name ?? "cycle #{$this->cycle_id}");
    }

    /** The area's allocation in cents; null when it isn't entered. */
    public function cents(StarArea $area): ?int
    {
        $amount = $this->getAttribute($area->column());

        return $amount === null ? null : Usd::cents((string) $amount);
    }
}
