<?php

namespace App\Modules\PublicPortal\Http\Controllers;

use App\Modules\PublicPortal\Models\Cms\CmsPage;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** A full-portal preview: private, never consults the public revision pointer. */
final class CmsPageDesignPreviewController
{
    public function __construct(private PresentationController $portal) {}

    public function __invoke(CmsPage $page, ?string $revision = null): Response
    {
        abort_unless(\App\Modules\PublicPortal\Services\Cms\CmsAccess::enabled(), 404);
        Gate::authorize('view', $page);

        $selected = $page->revisions()
            ->when($revision !== null, fn ($query) => $query->where('revision_number', (int) $revision))
            ->orderByDesc('revision_number')
            ->firstOrFail();

        return response($this->portal->pagePreview($selected, $page->slug)->render())
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}
