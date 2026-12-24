<?php

namespace App\Modules\ProjectPortfolio\GefSync\Models;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\NamedInAuditLog;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\Policies\SyncRunPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One GEF sync run, recorded when it is requested. Only the sync writes
 * these, so nothing is mass assignable.
 *
 * @property list<string> $warnings
 */
#[UsePolicy(SyncRunPolicy::class)]
final class SyncRun extends Model implements NamedInAuditLog
{
    /** The longest reason someone can give for a run. */
    public const int MAX_REASON_LENGTH = 500;

    /** @var array<string, mixed> */
    protected $attributes = [
        'activities' => 0,
        'activities_skipped' => 0,
        'projects_created' => 0,
        'changes_applied' => 0,
        'changes_pending' => 0,
        'conflicts' => 0,
        'warnings' => '[]',
    ];

    public function auditName(): string
    {
        return "GEF sync run #{$this->id}";
    }

    /** SA3: a failed fetch can be retried, as a new run. A failed upload is uploaded again instead. */
    public function isRetryable(): bool
    {
        return $this->status === SyncStatus::Failed && $this->trigger !== SyncTrigger::Upload;
    }

    /** @return BelongsTo<User, $this> */
    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /** @return HasMany<SyncRunFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(SyncRunFile::class);
    }

    /** @return HasMany<SyncChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(SyncChange::class);
    }

    /** @return HasMany<SyncUpload, $this> */
    public function uploads(): HasMany
    {
        return $this->hasMany(SyncUpload::class);
    }

    protected function casts(): array
    {
        return [
            'trigger' => SyncTrigger::class,
            'status' => SyncStatus::class,
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'warnings' => 'array',
        ];
    }
}
