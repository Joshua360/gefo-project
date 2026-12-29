<?php

namespace App\Modules\PublicPortal\Models\Cms;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Immutable editorial corrections; original image bytes and upload record never change. */
final class CmsMediaMetadataRevision extends Model
{
    protected $table = 'cms_media_metadata_revisions';
    protected $guarded = ['*'];
    public $timestamps = false;

    protected function casts(): array
    {
        return ['revision_number' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(CmsMediaAsset::class, 'media_asset_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
