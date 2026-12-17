<?php
namespace App\Modules\PublicPortal\Http\Controllers;

use App\Modules\PublicPortal\Models\Cms\CmsArticle;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class CmsArticleHistoryController
{
    public function __invoke(CmsArticle $article, ?string $revision = null): Response
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('view', $article);
        $selected = $article->revisions()->with(['creator', 'category'])
            ->when($revision !== null, fn ($query) => $query->where('revision_number', $revision))
            ->orderByDesc('revision_number')->firstOrFail();
        $revisions = $article->revisions()->select(['id', 'article_id', 'revision_number', 'title', 'category_id', 'created_by', 'created_at'])
            ->with(['creator', 'category'])->orderByDesc('revision_number')->paginate(20);

        return response()->view('gef-cms-articles::article-history', [
            'article' => $article, 'selected' => $selected, 'revisions' => $revisions,
        ])->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}
