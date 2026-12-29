<?php
namespace App\Modules\PublicPortal\Models\Cms;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class CmsMediaAsset extends Model
{
    protected $table = 'cms_media_assets';
    protected $guarded = ['*'];
    public $timestamps = false;

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'width' => 'integer', 'height' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    public function metadataRevisions(): HasMany
    {
        return $this->hasMany(CmsMediaMetadataRevision::class, 'media_asset_id');
    }

    /** Latest reviewed correction; no mutation to cms_media_assets. */
    public function latestMetadata(): HasOne
    {
        return $this->hasOne(CmsMediaMetadataRevision::class, 'media_asset_id')
            ->ofMany('revision_number', 'max');
    }

    /** Latest append-only library status event. Original media and metadata remain immutable. */
    public function latestLifecycleEvent(): HasOne
    {
        return $this->hasOne(CmsMediaLifecycleEvent::class, 'media_asset_id')->ofMany('id', 'max');
    }

    public function scopeInLibrary(Builder $query): Builder
    {
        return $query->whereDoesntHave('latestLifecycleEvent',
            fn (Builder $event): Builder => $event->where('action', 'trashed'));
    }

    public function scopeInTrash(Builder $query): Builder
    {
        return $query->whereHas('latestLifecycleEvent',
            fn (Builder $event): Builder => $event->where('action', 'trashed'));
    }

    public function isTrashed(): bool
    {
        return $this->latestLifecycleEvent?->action === 'trashed';
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
