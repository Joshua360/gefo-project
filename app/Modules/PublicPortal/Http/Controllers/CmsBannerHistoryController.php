<?php
namespace App\Modules\PublicPortal\Http\Controllers;

use App\Modules\PublicPortal\Models\Cms\CmsBanner;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class CmsBannerHistoryController
{
    public function __invoke(CmsBanner $banner, ?string $revision = null): Response
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('view', $banner);
        $selected = $banner->revisions()->with('creator')
            ->when($revision !== null, fn ($query) => $query->where('revision_number', $revision))
            ->orderByDesc('revision_number')->firstOrFail();
        $revisions = $banner->revisions()->select(['id', 'banner_id', 'revision_number', 'title', 'created_by', 'created_at'])
            ->with('creator')->orderByDesc('revision_number')->paginate(20);

        return response()->view('gef-cms::banner-history', [
            'banner' => $banner, 'selected' => $selected, 'revisions' => $revisions,
        ])->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}
