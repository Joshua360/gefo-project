<?php

declare(strict_types=1);

use App\Modules\IntegratedPlatform\Http\Controllers\WorkspaceController;
use App\Modules\IntegratedPlatform\Http\Controllers\FrontendReviewController;
use App\Shared\DemoAuth\Http\Middleware\DemoAuthOnly;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', DemoAuthOnly::class, 'auth:web'])
    ->prefix('platform')
    ->name('gef.platform.')
    ->group(function (): void {

        Route::get('/', [WorkspaceController::class, 'home'])
            ->name('home');

        // Keep internal presentation tools local-only.
        if (app()->environment(['local', 'testing'])) {
            Route::middleware('can:gef-demo-cms')
                ->group(function (): void {
                    Route::get(
                        '/internal-review',
                        [FrontendReviewController::class, 'internal']
                    )->name('internal');

                    Route::get(
                        '/tour',
                        [FrontendReviewController::class, 'tour']
                    )->name('tour');

                    Route::get(
                        '/readiness',
                        [FrontendReviewController::class, 'readiness']
                    )->name('readiness');
                });
        }

        Route::get('/{module}', [WorkspaceController::class, 'module'])
            ->where('module', 'f0[0-7]')
            ->name('module');

        Route::get(
            '/{module}/{section}',
            [WorkspaceController::class, 'section']
        )
            ->where('module', 'f0[0-7]')
            ->where('section', '[a-z][a-z0-9-]*')
            ->name('section');
    });
