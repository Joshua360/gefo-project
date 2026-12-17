<?php

use App\Modules\PublicPortal\Http\Controllers\CmsPreviewController;
use App\Shared\DemoAuth\Http\Controllers\MemberPreviewController;
use App\Shared\DemoAuth\Http\Controllers\SessionController;
use App\Shared\DemoAuth\Http\Controllers\WorkspaceController;
use App\Shared\DemoAuth\Http\Middleware\DemoAuthOnly;
use Illuminate\Support\Facades\Route;

Route::middleware([DemoAuthOnly::class, 'web'])
    ->group(function (): void {

        Route::middleware('guest:web')
            ->group(function (): void {

                Route::get(
                    '/login',
                    [SessionController::class, 'show']
                )->name('login');

                Route::post(
                    '/login',
                    [SessionController::class, 'store']
                )
                    ->middleware('throttle:gef-demo-login')
                    ->name('gef.auth.authenticate');
            });

        Route::middleware('auth:web')
            ->group(function (): void {

                Route::post(
                    '/logout',
                    [SessionController::class, 'destroy']
                )->name('logout');

                // Development-only member and CMS preview tools.
                if (app()->environment(['local', 'testing'])) {

                    Route::get(
                        '/members',
                        [WorkspaceController::class, 'members']
                    )->name('gef.members.dashboard');

                    Route::get(
                        '/members/profile',
                        [WorkspaceController::class, 'profile']
                    )->name('gef.members.profile');

                    Route::get(
                        '/members/projects',
                        [MemberPreviewController::class, 'projects']
                    )->name('gef.members.projects');

                    Route::get(
                        '/members/notifications',
                        [MemberPreviewController::class, 'notifications']
                    )->name('gef.members.notifications');

                    Route::prefix('cms-preview')
                        ->middleware('can:gef-demo-cms')
                        ->name('gef.cms.')
                        ->group(function (): void {

                            Route::get(
                                '/',
                                [WorkspaceController::class, 'cms']
                            )->name('preview');

                            Route::get(
                                '/pages/{slug}/edit',
                                [CmsPreviewController::class, 'edit']
                            )->name('pages.edit');

                            Route::get(
                                '/{section}',
                                [CmsPreviewController::class, 'section']
                            )
                                ->whereIn('section', [
                                    'pages',
                                    'news',
                                    'banners',
                                    'media',
                                    'publishing',
                                    'analytics',
                                    'menus',
                                    'settings',
                                ])
                                ->name('section');
                        });
                }
            });
    });
