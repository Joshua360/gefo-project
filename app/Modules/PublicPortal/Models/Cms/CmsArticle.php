<?php

namespace App\Modules\PublicPortal\Models\Cms;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class CmsArticle extends Model
{
    protected $table = 'cms_articles';
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['published_at' => 'immutable_datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(CmsArticleRevision::class, 'article_id');
    }

    public function latestRevision(): HasOne
    {
        return $this->hasOne(CmsArticleRevision::class, 'article_id')->ofMany('revision_number', 'max');
    }

    public function publishedRevision(): BelongsTo
    {
        return $this->belongsTo(CmsArticleRevision::class, 'published_revision_id');
    }

    // Future public readers must use this scope AND publishedRevision, never latestRevision.
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_revision_id')
            ->whereNotNull('published_at')->where('published_at', '<=', now());
    }
}
