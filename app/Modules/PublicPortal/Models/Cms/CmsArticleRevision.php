<?php

namespace App\Modules\PublicPortal\Models\Cms;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CmsArticleRevision extends Model
{
    protected $table = 'cms_article_revisions';
    protected $guarded = ['*'];
    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'revision_number' => 'integer'];
    }

    public function mediaAsset(): BelongsTo
    {
        return $this->belongsTo(CmsMediaAsset::class, 'media_asset_id');
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(CmsArticle::class, 'article_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CmsCategory::class, 'category_id');
    }
}
