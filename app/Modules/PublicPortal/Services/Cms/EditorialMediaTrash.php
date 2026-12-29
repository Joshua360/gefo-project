<?php

namespace App\Modules\PublicPortal\Services\Cms;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use App\Modules\PublicPortal\Models\Cms\CmsMediaLifecycleEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Safe deletion UX: move unused images to Trash, with reversible append-only events.
 * The original private file is intentionally retained for audit and recovery.
 * Saved page/article/banner revisions (published OR draft) must remain intact.
 */
final class EditorialMediaTrash
{
    public function trash(User $actor, CmsMediaAsset $asset): void
    {
        $current = User::query()->findOrFail($actor->getKey());
        Gate::forUser($current)->authorize('delete', $asset);

        DB::transaction(function () use ($current, $asset): void {
            $locked = CmsMediaAsset::query()->lockForUpdate()->findOrFail($asset->getKey());
            $locked->load('latestLifecycleEvent');
            if ($locked->isTrashed()) {
                return;
            }
            if ($this->isReferenced((int) $locked->getKey())) {
                throw ValidationException::withMessages([
                    'media' => 'This image is referenced by a saved page, article or banner (including drafts and history). Replace the image in those records before deleting it.',
                ]);
            }
            $this->record($locked, $current, 'trashed');
        });
    }

    /**
     * Move only unused media to Trash. Every record goes through the existing
     * reference and authorization checks; a protected image cannot block
     * deletion of other, unused selections.
     *
     * @param iterable<CmsMediaAsset> $assets
     * @return array{moved:int,skipped:int}
     */
    public function trashBatch(User $actor, iterable $assets): array
    {
        $moved = 0;
        $skipped = 0;
        $seen = [];
        foreach ($assets as $asset) {
            if (! $asset instanceof CmsMediaAsset) {
                ++$skipped;
                continue;
            }
            $id = (int) $asset->getKey();
            if (isset($seen[$id])) {
                ++$skipped;
                continue;
            }
            $seen[$id] = true;
            $fresh = CmsMediaAsset::query()->with('latestLifecycleEvent')->find($id);
            if (! $fresh || $fresh->isTrashed()) {
                ++$skipped;
                continue;
            }
            try {
                $this->trash($actor, $fresh);
                ++$moved;
            } catch (ValidationException $exception) {
                // Existing draft, published, and historical references must
                // remain protected, but an independent image can still move.
                ++$skipped;
            }
        }
        return ['moved' => $moved, 'skipped' => $skipped];
    }

    public function restore(User $actor, CmsMediaAsset $asset): void
    {
        $current = User::query()->findOrFail($actor->getKey());
        Gate::forUser($current)->authorize('restore', $asset);

        DB::transaction(function () use ($current, $asset): void {
            $locked = CmsMediaAsset::query()->lockForUpdate()->findOrFail($asset->getKey());
            $locked->load('latestLifecycleEvent');
            if (! $locked->isTrashed()) {
                return;
            }
            $this->record($locked, $current, 'restored');
        });
    }

    private function record(CmsMediaAsset $asset, User $actor, string $action): void
    {
        (new CmsMediaLifecycleEvent())->forceFill([
            'media_asset_id' => $asset->getKey(),
            'action' => $action,
            'actor_id' => $actor->getKey(),
            'created_at' => now(),
        ])->saveOrFail();
    }

    private function isReferenced(int $id): bool
    {
        if (DB::table('cms_article_revisions')->where('media_asset_id', $id)->exists()
            || DB::table('cms_banner_revisions')->where('media_asset_id', $id)->exists()) {
            return true;
        }

        // The builder stores media references in JSONB; match both integer and
        // string IDs at any nesting depth, including hidden and legacy blocks.
        return DB::table('cms_page_revisions')->whereRaw(
            <<<'SQL'
jsonb_path_exists(
    content_blocks,
    '$.**.media_asset_id ? (@ == $mediaId || @ == $mediaText)',
    jsonb_build_object('mediaId', to_jsonb(CAST(? AS bigint)), 'mediaText', to_jsonb(CAST(? AS text)))
)
SQL,
            [$id, (string) $id]
        )->exists();
    }
}
