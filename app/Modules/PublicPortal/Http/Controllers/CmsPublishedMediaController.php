<?php
namespace App\Modules\PublicPortal\Http\Controllers;

use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use App\Modules\PublicPortal\Services\Cms\{PublishedMediaAccess, EditorialImageFormat, EditorialMediaLibrary};
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CmsPublishedMediaController
{
    public function __invoke(CmsMediaAsset $asset, PublishedMediaAccess $access): StreamedResponse
    {
        abort_unless(\App\Modules\PublicPortal\Services\Cms\CmsAccess::publicMediaEnabled() && $access->permits($asset), 404);
        $extension = EditorialImageFormat::EXTENSIONS[$asset->mime_type] ?? null;
        abort_unless($extension && preg_match('/\A[0-9a-f]{32}\.'.preg_quote($extension,'/').'\z/', $asset->storage_path), 404);
        $disk = Storage::disk(EditorialMediaLibrary::DISK);
        abort_unless($disk->exists($asset->storage_path), 404);
        return $disk->response($asset->storage_path, 'published-'.$asset->getKey().'.'.$extension, [
            'Content-Type' => $asset->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], 'inline');
    }
}
