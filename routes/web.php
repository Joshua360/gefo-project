<?php

use App\Modules\PublicPortal\Http\Controllers\PresentationController;
use App\Modules\PublicPortal\Http\Middleware\PresentationOnly;
use Illuminate\Support\Facades\Route;

Route::get('/', [PresentationController::class, 'home'])
    ->middleware(PresentationOnly::class)
    ->name('gef.portal.entry');
