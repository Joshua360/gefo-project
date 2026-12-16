<?php

use App\Modules\PublicPortal\Http\Controllers\CmsPageHistoryController;
use App\Shared\DemoAuth\Http\Middleware\DemoAuthOnly;
use Illuminate\Support\Facades\Route;

Route::middleware([DemoAuthOnly::class, 'web', 'auth:web', 'can:gef-demo-cms'])
    ->get('/admin/cms-page-history/{page}/{revision?}', CmsPageHistoryController::class)
    ->whereNumber(['page', 'revision'])
    ->name('gef.cms.pages.history');
