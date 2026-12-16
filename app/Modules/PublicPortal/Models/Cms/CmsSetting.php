<?php
namespace App\Modules\PublicPortal\Models\Cms;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class CmsSetting extends Model
{
    protected $table = 'cms_settings';
    protected $guarded = ['*'];
    protected function casts(): array { return ['published_at'=>'immutable_datetime']; }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function revisions(): HasMany { return $this->hasMany(CmsSettingRevision::class, 'setting_id'); }
    public function latestRevision(): HasOne { return $this->hasOne(CmsSettingRevision::class, 'setting_id')->ofMany('revision_number','max'); }
    public function publishedRevision(): BelongsTo { return $this->belongsTo(CmsSettingRevision::class, 'published_revision_id'); }
    // Public readers must use this scope and publishedRevision, never latestRevision.
    public function scopePublished(Builder $query): Builder { return $query->whereNotNull('published_revision_id')->where('published_at','<=',now()); }
}
