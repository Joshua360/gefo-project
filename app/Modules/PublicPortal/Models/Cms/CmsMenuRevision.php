<?php
namespace App\Modules\PublicPortal\Models\Cms;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
final class CmsMenuRevision extends Model
{
    protected $table = 'cms_menu_revisions';
    protected $guarded = ['*'];
    public $timestamps = false;
    protected function casts(): array { return ['content'=>'array','revision_number'=>'integer','created_at'=>'immutable_datetime']; }
    public function menu(): BelongsTo { return $this->belongsTo(CmsMenu::class, 'menu_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
