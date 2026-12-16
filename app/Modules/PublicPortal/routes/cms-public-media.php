<?php

use App\Modules\PublicPortal\Http\Controllers\CmsPublishedMediaController;
use Illuminate\Support\Facades\Route;

Route::middleware('web')
    ->get('/portal/media/{asset}', CmsPublishedMediaController::class)
    ->whereNumber('asset')
    ->name('gef.portal.media.show');
