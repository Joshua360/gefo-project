<?php
namespace App\Modules\PublicPortal\Http\Controllers;

use App\Modules\PublicPortal\Models\Cms\CmsBanner;
use App\Modules\PublicPortal\Services\Cms\CmsContentReviewWorkflow;
use App\Modules\PublicPortal\Services\Cms\CmsContentEditorialChecks;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class CmsBannerHistoryController
{
    public function __invoke(CmsBanner $banner, ?string $revision = null): Response
    {
        abort_unless(\App\Modules\PublicPortal\Services\Cms\CmsAccess::enabled(), 404);
        Gate::authorize('view', $banner);
        $selected = $banner->revisions()->with(['creator', 'latestReviewEvent.actor', 'reviewEvents.actor'])
            ->when($revision !== null, fn ($query) => $query->where('revision_number', $revision))
            ->orderByDesc('revision_number')->firstOrFail();
        $revisions = $banner->revisions()->select(['id', 'banner_id', 'revision_number', 'title', 'created_by', 'created_at'])
            ->with('creator')->orderByDesc('revision_number')->paginate(20);

        return response()->view('gef-cms::banner-history', [
            'banner' => $banner, 'selected' => $selected, 'revisions' => $revisions,
            'reviewKind' => 'banner', 'reviewRecord' => $banner,
            'reviewState' => app(CmsContentReviewWorkflow::class)->state($selected),
            'reviewChecks' => app(CmsContentEditorialChecks::class)->inspect('banner', $banner, $selected),
        ])->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}
