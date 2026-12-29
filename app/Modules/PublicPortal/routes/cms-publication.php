<?php
use App\Modules\PublicPortal\Http\Controllers\LocalPublicationController;
use App\Modules\PublicPortal\Http\Controllers\CmsContentReviewController;
use App\Shared\DemoAuth\Http\Middleware\DemoAuthOnly;
use Illuminate\Support\Facades\Route;

Route::middleware([DemoAuthOnly::class,'web','auth:web','can:gef-cms-publish','throttle:10,1'])
    ->post('/admin/cms-publication/{kind}/{record}',LocalPublicationController::class)
    ->whereIn('kind',['page','article','banner','menu','setting'])->whereNumber('record')->name('gef.cms.release');

// Editorial decisions are distinct from publishing; authenticated and rate-limited.
Route::middleware([DemoAuthOnly::class, 'web', 'auth:web', 'can:gef-demo-cms', 'throttle:15,1'])
    ->post('/admin/cms-content-review/{kind}/{record}', CmsContentReviewController::class)
    ->whereIn('kind', ['article', 'banner', 'menu', 'setting'])->whereNumber('record')
    ->name('gef.cms.content.review');
