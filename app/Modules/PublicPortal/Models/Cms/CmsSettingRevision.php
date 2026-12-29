<?php
namespace App\Modules\PublicPortal\Models\Cms;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
final class CmsSettingRevision extends Model
{
    protected $table = 'cms_setting_revisions';
    protected $guarded = ['*'];
    public $timestamps = false;
    protected function casts(): array { return ['content'=>'array','revision_number'=>'integer','created_at'=>'immutable_datetime']; }
    public function setting(): BelongsTo { return $this->belongsTo(CmsSetting::class, 'setting_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function reviewEvents(): HasMany
    {
        return $this->hasMany(CmsContentReviewEvent::class, 'setting_revision_id');
    }

    public function latestReviewEvent(): HasOne
    {
        return $this->hasOne(CmsContentReviewEvent::class, 'setting_revision_id')->ofMany('id', 'max');
    }
}
