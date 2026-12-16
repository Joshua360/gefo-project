<?php

use Illuminate\Support\Facades\Route;
use App\Modules\PublicPortal\Http\Controllers\HomeController;

Route::middleware('web')
    ->name('public.')
    ->group(function () {

        Route::get('/f06-preview', [HomeController::class, 'index'])
            ->name('home');

    });
