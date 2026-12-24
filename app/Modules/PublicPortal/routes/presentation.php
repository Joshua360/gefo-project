<?php

use App\Modules\PublicPortal\Http\Controllers\PresentationController as Portal;
use App\Modules\PublicPortal\Http\Middleware\PresentationOnly;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', PresentationOnly::class])
    ->prefix('portal')->name('gef.portal.')->group(function (): void {
        Route::get('/', [Portal::class, 'home'])->name('home');
        Route::get('/pages/{slug}', [Portal::class, 'customPage'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('pages.show');
        Route::get('/about', [Portal::class, 'about'])->name('about');
        Route::get('/cycles', [Portal::class, 'cycles'])->name('cycles.index');
        Route::get('/cycles/{cycle}', [Portal::class, 'cycle'])->where('cycle', '[A-Z][A-Z0-9]*(?:-[A-Z0-9]+)*')->name('cycles.show');
        Route::get('/projects', [Portal::class, 'projects'])->name('projects.index');
        // Before /projects/{gefId}, so "export" isn't read as a GEF ID.
        Route::get('/projects/export', [Portal::class, 'exportProjects'])->middleware('throttle:30,1')->name('projects.export');
        Route::get('/projects/{gefId}', [Portal::class, 'project'])->name('projects.show');
        Route::get('/news', [Portal::class, 'news'])->name('news.index');
        Route::get('/news/{slug}', [Portal::class, 'article'])->name('news.show');
        Route::get('/gallery', [Portal::class, 'gallery'])->name('gallery');
        Route::get('/documents', [Portal::class, 'documents'])->name('documents');
        Route::get('/community', [Portal::class, 'community'])->name('community');
        Route::get('/contact', [Portal::class, 'contact'])->name('contact');
        Route::get('/search', [Portal::class, 'search'])->name('search');
        Route::get('/sitemap', [Portal::class, 'sitemap'])->name('sitemap');
        Route::get('/help', [Portal::class, 'help'])->name('help');
    });
