<?php

namespace App\Modules\PublicPortal\Models\Cms;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class CmsCategory extends Model
{
    protected $table = 'cms_categories';
    protected $guarded = ['*'];

    public function articleRevisions(): HasMany
    {
        return $this->hasMany(CmsArticleRevision::class, 'category_id');
    }
}
