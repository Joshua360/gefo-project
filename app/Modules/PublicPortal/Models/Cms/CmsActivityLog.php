<?php

namespace App\Modules\PublicPortal\Models\Cms;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CmsActivityLog extends Model
{
    protected $table = 'cms_activity_logs';
    protected $guarded = ['*'];
    public $timestamps = false;

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'immutable_datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CmsCategory::class, 'category_id');
    }

    public function bannerRevision(): BelongsTo
    {
        return $this->belongsTo(CmsBannerRevision::class, 'banner_revision_id');
    }

    public function pageRevision(): BelongsTo
    {
        return $this->belongsTo(CmsPageRevision::class, 'page_revision_id');
    }

    public function articleRevision(): BelongsTo
    {
        return $this->belongsTo(CmsArticleRevision::class, 'article_revision_id');
    }
}
