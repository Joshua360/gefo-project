<?php

namespace App\Modules\BusinessProcesses\Models;

use App\Models\User;
use App\Modules\BusinessProcesses\Enums\ApprovalStep;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One step in an item's history: who, what, when, and the reason or note
 * they gave. Append-only: a database trigger refuses changes and deletions.
 *
 * @property int $id
 * @property int $approval_item_id
 * @property ApprovalStep $step
 * @property int $user_id
 * @property int $revision
 * @property string|null $text
 * @property CarbonImmutable $created_at
 * @property-read User $user
 */
final class ApprovalEvent extends Model
{
    public const null UPDATED_AT = null;

    /** @return BelongsTo<ApprovalItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(ApprovalItem::class, 'approval_item_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'step' => ApprovalStep::class,
            'revision' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
