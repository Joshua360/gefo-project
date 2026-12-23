<?php

namespace App\Modules\ProjectPortfolio\Models;

use Database\Factories\AgencyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A GEF agency, such as UNDP, or a partner that executes projects. */
#[Fillable(['code', 'name', 'iati_org_ref', 'is_gef_agency'])]
#[UseFactory(AgencyFactory::class)]
final class Agency extends Model
{
    /** @use HasFactory<AgencyFactory> */
    use HasFactory;

    /** @return BelongsToMany<Project, $this> */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    protected function casts(): array
    {
        return [
            'is_gef_agency' => 'boolean',
        ];
    }
}
