<?php

namespace App\Modules\BusinessProcesses\Models;

use App\Models\User;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Policies\ApprovalItemPolicy;
use App\Modules\IdentityAdministration\Audit\NamedInAuditLog;
use App\Modules\ProjectPortfolio\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Something waiting for an OFP approver before the public sees it (step 9,
 * F04): which kind of thing, for which project, where it is in the workflow,
 * who sent it and who reviews it. What was sent is in its revisions, and
 * what happened to it in its history. Only Approvals changes an item, so
 * nothing is mass assignable, and a database trigger refuses moves the
 * workflow doesn't allow.
 *
 * @property int $id
 * @property string $kind
 * @property int $project_id
 * @property int|null $subject_id
 * @property ApprovalStatus $status
 * @property int $revision_count
 * @property int $submitted_by
 * @property CarbonImmutable $submitted_at
 * @property int|null $reviewer_id
 * @property CarbonImmutable|null $taken_at
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property bool $self_approved
 * @property-read Project $project
 * @property-read User $submitter
 * @property-read User|null $reviewer
 * @property-read ApprovalRevision $latestRevision
 */
#[UsePolicy(ApprovalItemPolicy::class)]
final class ApprovalItem extends Model implements NamedInAuditLog
{
    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Who sent the latest revision.
     *
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /** @return HasMany<ApprovalRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(ApprovalRevision::class)->orderBy('number');
    }

    /**
     * What was sent last: what an approver decides on.
     *
     * @return HasOne<ApprovalRevision, $this>
     */
    public function latestRevision(): HasOne
    {
        return $this->hasOne(ApprovalRevision::class)->ofMany('number', 'max');
    }

    /** @return HasMany<ApprovalEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ApprovalEvent::class)->orderBy('id');
    }

    /**
     * The notices sent about it (step 9d), newest first.
     *
     * @return HasMany<NoticeDelivery, $this>
     */
    public function noticeDeliveries(): HasMany
    {
        return $this->hasMany(NoticeDelivery::class)->orderByDesc('id');
    }

    /**
     * Items not decided yet.
     *
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', ApprovalStatus::ACTIVE);
    }

    /** Whether the user sent any revision of the item, so the four-eyes rule applies to them. */
    public function wasSentBy(User $user): bool
    {
        return $this->revisions()->where('submitted_by', $user->getKey())->exists();
    }

    public function auditName(): string
    {
        return "Approvals item #{$this->id}";
    }

    protected function casts(): array
    {
        return [
            'status' => ApprovalStatus::class,
            'subject_id' => 'integer',
            'revision_count' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'taken_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'self_approved' => 'boolean',
        ];
    }
}
