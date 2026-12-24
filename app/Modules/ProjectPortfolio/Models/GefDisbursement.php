<?php

namespace App\Modules\ProjectPortfolio\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A payment GEF lists for a project, as its files give it: GEF's figure for
 * the whole project, every country included. A negative amount reverses an
 * earlier payment. Only the GEF sync writes these.
 *
 * @property string $disbursed_on as PostgreSQL gives a date: "2021-09-14"
 */
final class GefDisbursement extends Model
{
    public const UPDATED_AT = null;

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Oldest first; on the same day, the smaller amount first.
     *
     * @param  Builder<self>  $query
     */
    public function scopeInOrder(Builder $query): void
    {
        $query->orderBy('disbursed_on')->orderBy('amount_usd')->orderBy('id');
    }

    protected function casts(): array
    {
        return [
            'amount_usd' => 'decimal:2',
        ];
    }
}
