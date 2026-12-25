<?php

namespace App\Modules\BusinessProcesses\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One sending of an item: a fixed copy of what the public would see if it
 * were approved (TOR M09-006). Approving publishes from the latest one. A
 * database trigger refuses any change or deletion, so what was approved stays
 * exactly as it was.
 *
 * @property int $id
 * @property int $approval_item_id
 * @property int $number
 * @property array<string, mixed> $snapshot
 * @property string|null $note
 * @property int $submitted_by
 * @property CarbonImmutable $created_at
 * @property-read User $submitter
 */
final class ApprovalRevision extends Model
{
    public const null UPDATED_AT = null;

    /** @return BelongsTo<ApprovalItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(ApprovalItem::class, 'approval_item_id');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'snapshot' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
