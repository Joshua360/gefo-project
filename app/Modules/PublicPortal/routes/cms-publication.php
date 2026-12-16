<?php
use App\Modules\PublicPortal\Http\Controllers\LocalPublicationController;
use App\Shared\DemoAuth\Http\Middleware\DemoAuthOnly;
use Illuminate\Support\Facades\Route;

Route::middleware([DemoAuthOnly::class,'web','auth:web','can:gef-demo-cms','throttle:30,1'])
    ->post('/admin/cms-publication/{kind}/{record}',LocalPublicationController::class)
    ->whereIn('kind',['page','article','banner','menu','setting'])->whereNumber('record')->name('gef.cms.release');
