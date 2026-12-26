<?php

namespace App\Modules\BusinessProcesses\Models;

use App\Models\User;
use App\Modules\BusinessProcesses\Enums\DeliveryStatus;
use App\Modules\BusinessProcesses\Enums\NoticeType;
use App\Modules\BusinessProcesses\Policies\NoticeDeliveryPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One notice to one person (step 9d, TOR M09-003): what it said, whether it
 * reached their bell, and what happened to its email. Only NoticeSender and
 * SendNoticeEmail write it, so nothing is mass assignable, and the database
 * keeps every row and refuses changes to what a notice said.
 *
 * @property int $id
 * @property NoticeType $notice
 * @property int $user_id
 * @property int|null $approval_item_id
 * @property string $subject
 * @property string $body
 * @property string|null $url
 * @property DeliveryStatus|null $in_app_status
 * @property DeliveryStatus|null $email_status
 * @property int $email_attempts
 * @property string|null $email_error
 * @property CarbonImmutable|null $emailed_at
 * @property CarbonImmutable|null $digest_on
 * @property CarbonImmutable $created_at
 * @property-read User $user
 * @property-read ApprovalItem|null $approvalItem
 */
#[UsePolicy(NoticeDeliveryPolicy::class)]
final class NoticeDelivery extends Model
{
    /** The longest error kept for a failed email. */
    public const int MAX_ERROR_LENGTH = 500;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ApprovalItem, $this> */
    public function approvalItem(): BelongsTo
    {
        return $this->belongsTo(ApprovalItem::class);
    }

    /** @return list<string> the body's lines, as the notice shows them */
    public function lines(): array
    {
        return array_values(array_filter(explode("\n", $this->body), static fn (string $line): bool => trim($line) !== ''));
    }

    protected function casts(): array
    {
        return [
            'notice' => NoticeType::class,
            'in_app_status' => DeliveryStatus::class,
            'email_status' => DeliveryStatus::class,
            'email_attempts' => 'integer',
            'emailed_at' => 'immutable_datetime',
            'digest_on' => 'immutable_date',
        ];
    }
}
