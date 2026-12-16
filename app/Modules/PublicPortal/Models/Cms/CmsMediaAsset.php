<?php
namespace App\Modules\PublicPortal\Models\Cms;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CmsMediaAsset extends Model
{
    protected $table = 'cms_media_assets';
    protected $guarded = ['*'];
    public $timestamps = false;

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'width' => 'integer', 'height' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
