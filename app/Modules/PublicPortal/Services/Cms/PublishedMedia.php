<?php
namespace App\Modules\PublicPortal\Services\Cms;

use Illuminate\Support\Facades\Route;

final class PublishedMedia
{
    /** Only a URL; the controller independently checks active publication ownership. */
    public static function url(mixed $assetId): ?string
    {
        if (! app()->environment(['local', 'testing']) || ! Route::has('gef.portal.media.show')) {
            return null;
        }
        if ((! is_int($assetId) && ! is_string($assetId)) || ! preg_match('/\A[1-9][0-9]*\z/', (string) $assetId)) {
            return null;
        }
        return route('gef.portal.media.show', ['asset' => $assetId]);
    }
}
