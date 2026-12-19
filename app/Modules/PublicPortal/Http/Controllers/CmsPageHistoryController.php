<?php
namespace App\Modules\PublicPortal\Http\Controllers;

use App\Modules\PublicPortal\Models\Cms\CmsPage;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class CmsPageHistoryController
{
    public function __invoke(CmsPage $page, ?string $revision = null): Response
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('view', $page);
        $selected = $page->revisions()->with('creator')
            ->when($revision !== null, fn ($query) => $query->where('revision_number', $revision))
            ->orderByDesc('revision_number')->firstOrFail();
        $revisions = $page->revisions()->select(['id', 'page_id', 'revision_number', 'title', 'created_by', 'created_at'])
            ->with('creator')->orderByDesc('revision_number')->paginate(20);

        return response()->view('gef-cms::page-history', [
            'page' => $page, 'selected' => $selected, 'revisions' => $revisions,
        ])->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}
