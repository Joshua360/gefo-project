<?php
namespace App\Modules\PublicPortal\Http\Controllers;

use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Services\Cms\CmsPageEditorialReview;
use App\Modules\PublicPortal\Services\Cms\CmsPageReviewWorkflow;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class CmsPageHistoryController
{
    public function __invoke(CmsPage $page, ?string $revision = null): Response
    {
        abort_unless(\App\Modules\PublicPortal\Services\Cms\CmsAccess::enabled(), 404);
        Gate::authorize('view', $page);
        $selected = $page->revisions()->with(['creator', 'latestReviewEvent.actor', 'reviewEvents.actor'])
            ->when($revision !== null, fn ($query) => $query->where('revision_number', $revision))
            ->orderByDesc('revision_number')->firstOrFail();
        $revisions = $page->revisions()->select(['id', 'page_id', 'revision_number', 'title', 'created_by', 'created_at'])
            ->with('creator')->orderByDesc('revision_number')->paginate(20);

        return response()->view('gef-cms::page-history', [
            'page' => $page, 'selected' => $selected, 'revisions' => $revisions,
            'review' => app(CmsPageEditorialReview::class)->inspect($page, $selected),
            'reviewState' => app(CmsPageReviewWorkflow::class)->state($selected),
        ])->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}
