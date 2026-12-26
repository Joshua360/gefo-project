<?php

namespace App\Modules\ProjectPortfolio\Models;

use App\Modules\AnalyticsIntelligence\Models\StarAllocation;
use Database\Factories\CycleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A GEF funding cycle: the pilot phase, then GEF-1 to GEF-9. */
#[Fillable(['code', 'name', 'starts_on', 'ends_on'])]
#[UseFactory(CycleFactory::class)]
final class Cycle extends Model
{
    /** @use HasFactory<CycleFactory> */
    use HasFactory;

    /** @return HasMany<Project, $this> */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * Kenya's STAR allocation for the cycle (step 10e), from GEF-5 on; none
     * until the OFP enters it.
     *
     * @return HasOne<StarAllocation, $this>
     */
    public function starAllocation(): HasOne
    {
        return $this->hasOne(StarAllocation::class);
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
        ];
    }
}
