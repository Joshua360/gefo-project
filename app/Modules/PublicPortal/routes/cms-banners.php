<?php

use App\Modules\PublicPortal\Http\Controllers\CmsBannerHistoryController;
use App\Shared\DemoAuth\Http\Middleware\DemoAuthOnly;
use Illuminate\Support\Facades\Route;

Route::middleware([DemoAuthOnly::class, 'web', 'auth:web', 'can:gef-demo-cms'])
    ->get('/admin/cms-banner-history/{banner}/{revision?}', CmsBannerHistoryController::class)
    ->whereNumber(['banner', 'revision'])
    ->name('gef.cms.banners.history');
