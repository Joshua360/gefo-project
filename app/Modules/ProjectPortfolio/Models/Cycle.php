<?php

namespace App\Modules\ProjectPortfolio\Models;

use Database\Factories\CycleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
        ];
    }
}
