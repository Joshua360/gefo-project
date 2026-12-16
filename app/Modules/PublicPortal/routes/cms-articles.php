<?php

use App\Modules\PublicPortal\Http\Controllers\CmsArticleHistoryController;
use App\Shared\DemoAuth\Http\Middleware\DemoAuthOnly;
use Illuminate\Support\Facades\Route;

Route::middleware([DemoAuthOnly::class, 'web', 'auth:web', 'can:gef-demo-cms'])
    ->get('/admin/cms-article-history/{article}/{revision?}', CmsArticleHistoryController::class)
    ->whereNumber(['article', 'revision'])
    ->name('gef.cms.articles.history');
