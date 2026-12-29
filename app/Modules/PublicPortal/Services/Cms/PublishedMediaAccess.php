<?php
namespace App\Modules\PublicPortal\Services\Cms;

use App\Modules\PublicPortal\Models\Cms\{CmsMediaAsset, CmsBanner, CmsArticle};
use Illuminate\Support\Facades\DB;

/** Must consult published_revision_id; latest drafts may NEVER grant public access. */
final class PublishedMediaAccess
{
    public function permits(CmsMediaAsset $asset): bool
    {
        if (! CmsAccess::publicMediaEnabled() || $asset->isTrashed()) return false;
        $id = (int) $asset->getKey();
        if (CmsBanner::query()->published()->whereHas('publishedRevision',
            fn ($q) => $q->where('media_asset_id', $id)->where('enabled', true)
        )->exists()) return true;
        if (CmsArticle::query()->published()->whereHas('publishedRevision',
            fn ($q) => $q->where('media_asset_id', $id)
        )->exists()) return true;
        // JSONB contains optional block references, only inside visible blocks in the
        // specifically published revision of a currently published page.
        return DB::table('cms_pages as p')
            ->join('cms_page_revisions as r', 'p.published_revision_id', '=', 'r.id')
            ->whereNotNull('p.published_at')
            ->where('p.published_at', '<=', now())
            ->whereRaw("EXISTS (SELECT 1 FROM jsonb_array_elements(r.content_blocks) AS block WHERE (block->>'type') IN ('hero', 'image_text', 'image', 'home_hero', 'home_cycles', 'portal_intro') AND (block->'data'->>'visible') = 'true' AND (block->'data'->>'media_asset_id') = ?)", [(string) $id])
            ->exists();
    }
}
