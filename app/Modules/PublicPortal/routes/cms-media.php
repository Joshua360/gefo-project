<?php
use App\Modules\PublicPortal\Http\Controllers\CmsMediaPreviewController;
use App\Shared\DemoAuth\Http\Middleware\DemoAuthOnly;
use Illuminate\Support\Facades\Route;

Route::middleware([DemoAuthOnly::class,'web','auth:web','can:gef-demo-cms'])
    ->get('/admin/cms-media-preview/{asset}', CmsMediaPreviewController::class)
    ->whereNumber('asset')->name('gef.cms.media.preview');
