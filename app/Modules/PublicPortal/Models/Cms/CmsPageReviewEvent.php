<?php

namespace App\Modules\PublicPortal\Models\Cms;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only editorial decisions. Never update or delete a saved review event. */
final class CmsPageReviewEvent extends Model
{
    protected $table = 'cms_page_review_events';
    protected $guarded = ['*'];
    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(CmsPage::class, 'page_id');
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(CmsPageRevision::class, 'page_revision_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
