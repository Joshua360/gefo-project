<?php

namespace App\Modules\PublicPortal\Http\Controllers;

use App\Modules\PublicPortal\Services\CmsPreviewContent;
use App\Modules\PublicPortal\Services\PresentationContent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class CmsPreviewController
{
    public function section(Request $request, string $section, CmsPreviewContent $content, PresentationContent $public): Response
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('gef-demo-cms');

        // Explicit view mapping: never resolve a template directly from a URL.
        $data = match ($section) {
            'pages' => ['title' => 'Pages', 'pages' => $content->pages()],
            'news' => ['title' => 'News & articles', 'articles' => $public->articles()],
            'banners' => ['title' => 'Homepage banners'],
            'media' => ['title' => 'Media library', 'assets' => $content->media()],
            'publishing' => ['title' => 'Publishing queue', 'items' => $content->queue()],
            'analytics' => ['title' => 'Website analytics'],
            'menus' => ['title' => 'Navigation menus', 'navigation' => $public->navigation()],
            'settings' => ['title' => 'Site settings'],
            default => abort(404),
        };

        return response()->view('public-portal::cms-preview.'.$section, $data + ['user' => $request->user('web')])
            ->header('Cache-Control', 'private, no-store');
    }

    public function edit(Request $request, string $slug, CmsPreviewContent $content): Response
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('gef-demo-cms');
        $page = $content->findPage($slug);
        abort_if($page === null, 404);

        return response()->view('public-portal::cms-preview.editor', ['page' => $page, 'user' => $request->user('web')])
            ->header('Cache-Control', 'private, no-store');
    }
}
