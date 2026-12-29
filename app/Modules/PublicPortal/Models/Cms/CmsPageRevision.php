<?php

namespace App\Modules\PublicPortal\Models\Cms;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class CmsPageRevision extends Model
{
    protected $table = 'cms_page_revisions';
    protected $guarded = ['*'];
    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'revision_number' => 'integer', 'content_blocks' => 'array'];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(CmsPage::class, 'page_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewEvents(): HasMany
    {
        return $this->hasMany(CmsPageReviewEvent::class, 'page_revision_id');
    }

    public function latestReviewEvent(): HasOne
    {
        return $this->hasOne(CmsPageReviewEvent::class, 'page_revision_id')->ofMany('id', 'max');
    }
}
