<?php
namespace App\Modules\PublicPortal\Services\Cms;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\{CmsPage,CmsPageRevision,CmsArticle,CmsBanner,CmsMenu,CmsSetting,CmsActivityLog,CmsMediaAsset};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Revision-pointer publication with explicit role and environment protections. */
final class LocalPublicationService
{
    public const TYPES = ['page'=>CmsPage::class,'article'=>CmsArticle::class,'banner'=>CmsBanner::class,'menu'=>CmsMenu::class,'setting'=>CmsSetting::class];
    public const HISTORY = ['page'=>'gef.cms.pages.history','article'=>'gef.cms.articles.history','banner'=>'gef.cms.banners.history','menu'=>'gef.cms.menus.history','setting'=>'gef.cms.settings.history'];


    /** Reject production publication when a revision points to missing private media. */
    private function assertProductionMediaReady(string $kind, object $revision): void
    {
        $ids = [];
        if (in_array($kind, ['banner', 'article'], true) && $revision->media_asset_id) {
            $ids[] = (int) $revision->media_asset_id;
        }
        if ($kind === 'page') {
            foreach ($revision->content_blocks ?? [] as $block) {
                $data = is_array($block['data'] ?? null) ? $block['data'] : [];
                if (($data['visible'] ?? true) !== true) continue;
                $id = $data['media_asset_id'] ?? null;
                if ((is_int($id) || is_string($id)) && preg_match('/\A[1-9][0-9]*\z/', (string) $id)) {
                    $ids[] = (int) $id;
                }
            }
        }
        $ids = array_unique($ids);
        if ($ids && ! CmsAccess::publicMediaEnabled()) {
            throw ValidationException::withMessages(['release' => 'Enable and verify published media delivery before publishing this image-based revision.']);
        }
        $disk = Storage::disk(EditorialMediaLibrary::DISK);
        foreach ($ids as $id) {
            $asset = CmsMediaAsset::query()->find($id);
            if (! $asset || ! $disk->exists($asset->storage_path)) {
                throw ValidationException::withMessages(['release' => 'A referenced media file is missing from the persistent library. Restore it before publishing.']);
            }
        }
    }

    /** Articles and banners retain their existing metadata review requirements. */
    private function assertMetadataReviewed(string $kind, object $revision): void
    {
        $ids = [];
        if (in_array($kind, ['banner', 'article'], true) && $revision->media_asset_id) {
            $ids[] = (int) $revision->media_asset_id;
        }
        if ($kind === 'page') {
            foreach ($revision->content_blocks ?? [] as $block) {
                $data = is_array($block['data'] ?? null) ? $block['data'] : [];
                if (($data['visible'] ?? true) !== true) continue;
                if (isset($data['media_asset_id']) && is_numeric($data['media_asset_id'])) {
                    $ids[] = (int) $data['media_asset_id'];
                }
            }
        }
        if (! $ids) return;
        foreach (CmsMediaAsset::query()->with('latestMetadata')->whereIn('id', array_unique($ids))->get() as $asset) {
            if (! app(EditorialMediaMetadata::class)->isReady($asset)) {
                throw ValidationException::withMessages([
                    'release' => 'Image #'.$asset->getKey().' still has a provisional description. Review it in Media library before publishing.',
                ]);
            }
            if ($kind === 'article' && (int) $revision->media_asset_id === (int) $asset->getKey()
                && EditorialMediaMetadata::needsReview($revision->media_image_alt ?? $asset->alt_text)) {
                throw ValidationException::withMessages([
                    'release' => 'This article draft still contains the old provisional image description. Reopen and save the article after reviewing its image.',
                ]);
            }
        }
    }

    /**
     * A CMS publisher's ordinary page Save is also a publication decision.
     * Draft and publication must commit together, or neither may commit.
     * Human review events are NOT fabricated: this action has its own audit entry.
     */
    public function savePageAndPublish(
        User $actor,
        CmsPage $page,
        int $expectedRevision,
        int $expectedPointer,
        array $content,
    ): CmsPageRevision {
        if (!CmsAccess::enabled() || !$actor->exists) {
            throw new AuthorizationException('CMS publication is not available.');
        }
        $current = User::query()->find($actor->getKey());
        if (!$current) throw new AuthorizationException('Account not found.');
        Gate::forUser($current)->authorize('gef-cms-publish');

        return DB::transaction(function () use ($current, $page, $expectedRevision, $expectedPointer, $content): CmsPageRevision {
            $locked = CmsPage::query()->lockForUpdate()->findOrFail($page->getKey());
            Gate::forUser($current)->authorize('update', $locked);
            if ((int) ($locked->published_revision_id ?? 0) !== $expectedPointer) {
                throw ValidationException::withMessages(['release' => 'The published page changed in another session. Reload this page before saving.']);
            }

            $saved = app(DraftContentService::class)->revisePage($current, $locked, $expectedRevision, $content);
            $this->performRelease($current, 'page', (int) $locked->getKey(), (int) $saved->getKey(), $expectedPointer, false, true);
            return $saved;
        }, 3);
    }

    /** The separate Review & history release always retains its approval policy. */
    public function release(User $actor, string $kind, int $id, int $revision, int $expectedPointer, bool $withdraw = false): void
    {
        $this->performRelease($actor, $kind, $id, $revision, $expectedPointer, $withdraw, false);
    }

    /** The direct-save exception is private; HTTP publication cannot request it. */
    private function performRelease(User $actor, string $kind, int $id, int $revision, int $expectedPointer, bool $withdraw, bool $publisherSave): void
    {
        if (!CmsAccess::enabled() || !$actor->exists || !isset(self::TYPES[$kind])) {
            throw new AuthorizationException('CMS publication is not available.');
        }
        $current = User::query()->find($actor->getKey());
        if (!$current) throw new AuthorizationException('Account not found.');
        Gate::forUser($current)->authorize('gef-cms-publish');
        $class = self::TYPES[$kind];
        DB::transaction(function () use ($current,$kind,$class,$id,$revision,$expectedPointer,$withdraw,$publisherSave): void {
            $record = $class::query()->lockForUpdate()->findOrFail($id);
            Gate::forUser($current)->authorize('update', $record);
            $pointer = (int) ($record->published_revision_id ?? 0);
            if ($pointer !== $expectedPointer) {
                throw ValidationException::withMessages(['release'=>'Publication changed. Reload the history before continuing.']);
            }
            $selected = $record->revisions()->whereKey($revision)->firstOrFail();
            if (! $withdraw) {
                // A page's optional image descriptions are editorial warnings,
                // not blockers for an authorized publisher's Save. Other content
                // families retain their existing publication policies.
                if ($kind !== 'page') {
                    $this->assertMetadataReviewed($kind, $selected);
                }
                if (! CmsAccess::isDevelopment()) {
                    $this->assertProductionMediaReady($kind, $selected);
                }
            }
            if (! $withdraw && $kind === 'page') {
                $review = app(CmsPageEditorialReview::class)->inspect($record, $selected);
                if (!$review['ready']) {
                    throw ValidationException::withMessages([
                        'release' => 'Resolve page editorial issues before publishing: '.implode(' ', $review['blockers']),
                    ]);
                }
            }
            // Human approval is optional for local migration tests, mandatory if CMS is ever enabled outside local/testing.
            $approvalRequired = !CmsAccess::isDevelopment() || config('gef_cms.require_editorial_approval', false) === true;
            if (! $withdraw && $kind !== 'page' && $approvalRequired) {
                $checks = app(CmsContentEditorialChecks::class)->inspect($kind, $record, $selected);
                if (! $checks['ready']) {
                    throw ValidationException::withMessages(['release' => 'Resolve editorial blockers before publication: '.implode(' ', $checks['blockers'])]);
                }
                if (! app(CmsContentReviewWorkflow::class)->approved($selected)) {
                    throw ValidationException::withMessages(['release' => 'This exact saved revision needs editorial approval. Open Preview & history.']);
                }
            }
            if (! $withdraw && ! $publisherSave && $kind === 'page' && ($approvalRequired
                || config('gef_cms.require_page_review_approval', false) === true)) {
                if (! app(CmsPageReviewWorkflow::class)->approved($selected)) {
                    throw ValidationException::withMessages([
                        'release' => 'This exact saved page revision requires publisher approval before publication. Open Review & history.',
                    ]);
                }
            }
            if ($withdraw) {
                if ($pointer !== $revision) throw ValidationException::withMessages(['release'=>'Select the currently published revision to withdraw it.']);
                $next = null;
            } else {
                $latest = $record->revisions()->orderByDesc('revision_number')->firstOrFail();
                if ((int)$latest->getKey() !== $revision) throw ValidationException::withMessages(['release'=>'Only the latest saved revision can be published. Reload before continuing.']);
                if ($kind === 'article' && in_array($record->slug, ['portfolio-briefing-preview','field-stories-preview','knowledge-sharing-preview'], true)) {
                    throw ValidationException::withMessages(['release'=>'This slug is reserved for the original illustrative article. Create an article with a different slug.']);
                }
                if ($pointer === $revision && $record->published_at?->lte(now())) return;
                $next = $revision;
            }
            $record->forceFill(['published_revision_id'=>$next,'published_at'=>$next === null ? null : now()])->save();
            $log = new CmsActivityLog;
            $mode = CmsAccess::isDevelopment() ? 'demo' : 'cms';
            $log->forceFill(['actor_id'=>$current->getKey(),'action'=>$kind.'.'.$mode.($withdraw ? '.withdrawn' : ($publisherSave ? '.direct_published' : '.published')),$kind.'_revision_id'=>$selected->getKey(),'details'=>['revision_number'=>$selected->revision_number,'previous_published_revision_id'=>$pointer ?: null,'new_published_revision_id'=>$next,'mode'=>$mode === 'demo' ? 'local_demo' : 'production_cms','publication_method'=>$publisherSave ? 'authorized_publisher_save' : 'separate_release'],'created_at'=>now()])->save();
        });
    }
}
