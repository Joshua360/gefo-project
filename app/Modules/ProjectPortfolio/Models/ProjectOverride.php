<?php

namespace App\Modules\ProjectPortfolio\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A staff correction to a field GEF publishes, with the reason. The GEF value
 * stays in the project's gef_ column.
 */
#[Fillable(['field', 'value', 'reason', 'user_id'])]
final class ProjectOverride extends Model
{
    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }
}
