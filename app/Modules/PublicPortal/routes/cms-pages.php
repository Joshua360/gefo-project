<?php

use App\Modules\PublicPortal\Http\Controllers\CmsPageHistoryController;
use App\Modules\PublicPortal\Http\Controllers\CmsPageDesignPreviewController;
use App\Modules\PublicPortal\Http\Controllers\CmsPageReviewController;
use App\Shared\DemoAuth\Http\Middleware\DemoAuthOnly;
use Illuminate\Support\Facades\Route;

Route::middleware([DemoAuthOnly::class, 'web', 'auth:web', 'can:gef-demo-cms'])
    ->get('/admin/cms-page-history/{page}/{revision?}', CmsPageHistoryController::class)
    ->whereNumber(['page', 'revision'])
    ->name('gef.cms.pages.history');


Route::middleware([DemoAuthOnly::class, 'web', 'auth:web', 'can:gef-demo-cms'])
    ->get('/admin/cms-home-preview/{page}/{revision?}', CmsPageDesignPreviewController::class)
    ->whereNumber(['page', 'revision'])
    ->name('gef.cms.pages.full-preview');

// A review action never changes the public revision pointer. CSRF and CMS authorization apply.
Route::middleware([DemoAuthOnly::class, 'web', 'auth:web', 'can:gef-demo-cms', 'throttle:15,1'])
    ->post('/admin/cms-page-review/{page}', CmsPageReviewController::class)
    ->whereNumber('page')->name('gef.cms.pages.review');
