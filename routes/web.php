<?php

use App\Modules\PublicPortal\Http\Controllers\PresentationController;
use App\Modules\PublicPortal\Http\Middleware\PresentationOnly;
use Illuminate\Support\Facades\Route;

// Local client demonstration only. Preserve the production welcome route.
if (app()->environment(['local', 'testing'])) {
    Route::get('/', [PresentationController::class, 'home'])
        ->middleware(PresentationOnly::class)
        ->name('gef.portal.entry');
} else {
    Route::get('/', function () {
        return view('welcome');
    });
}
