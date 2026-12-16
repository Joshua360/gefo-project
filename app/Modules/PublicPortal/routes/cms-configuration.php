<?php
use App\Modules\PublicPortal\Http\Controllers\CmsConfigurationHistoryController;
use App\Shared\DemoAuth\Http\Middleware\DemoAuthOnly;
use Illuminate\Support\Facades\Route;
Route::middleware([DemoAuthOnly::class,'web','auth:web','can:gef-demo-cms'])->group(function (): void {
    Route::get('/admin/cms-menu-history/{menu}/{revision?}',[CmsConfigurationHistoryController::class,'menu'])->whereNumber(['menu','revision'])->name('gef.cms.menus.history');
    Route::get('/admin/cms-setting-history/{setting}/{revision?}',[CmsConfigurationHistoryController::class,'settings'])->whereNumber(['setting','revision'])->name('gef.cms.settings.history');
});
