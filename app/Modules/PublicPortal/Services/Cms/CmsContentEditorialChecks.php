<?php

namespace App\Modules\PublicPortal\Services\Cms;

use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Read-only checks of the exact saved article, banner, menu or settings revision. */
final class CmsContentEditorialChecks
{
    /** @return array{ready:bool,label:string,blockers:list<string>,warnings:list<string>,is_latest:bool,is_public:bool} */
    public function inspect(string $kind, Model $record, Model $revision): array
    {
        $blockers = [];
        $warnings = [];

        if ($kind === 'article') {
            if (trim((string) $revision->title) === '') $blockers[] = 'Add an article title.';
            $text = html_entity_decode(strip_tags((string) $revision->body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('/[^\p{Z}\s\x{200B}\x{FEFF}]/u', $text) !== 1) $blockers[] = 'Add article body text.';
            if (trim((string) $revision->summary) === '') $warnings[] = 'Add a short summary before releasing this article.';
            $this->checkMedia($revision->media_asset_id, $blockers);
            if ($revision->media_asset_id && EditorialMediaMetadata::needsReview((string) $revision->media_image_alt)) {
                $blockers[] = 'Save a new article revision after reviewing its featured image description.';
            }
        } elseif ($kind === 'banner') {
            if (trim((string) $revision->title) === '') $blockers[] = 'Add a banner headline.';
            if (EditorialMediaMetadata::needsReview((string) $revision->image_alt)) $blockers[] = 'Add descriptive banner alternative text.';
            if (!array_key_exists((string) $revision->image_key, CmsBlockContent::IMAGES)) $blockers[] = 'Choose a supported fallback illustration.';
            if ((bool) $revision->cta_label !== (bool) $revision->cta_target) $blockers[] = 'Provide both the button label and destination, or neither.';
            if ($revision->cta_target && !CmsBlockContent::targetUrl((string) $revision->cta_target)) $blockers[] = 'Choose an approved banner button destination.';
            $this->checkMedia($revision->media_asset_id, $blockers);
            if (!$revision->enabled) $warnings[] = 'This banner is disabled and will not display even after publication.';
        } elseif ($kind === 'menu') {
            try {
                $validated = CmsSiteConfiguration::menu(is_array($revision->content) ? $revision->content : []);
                $visible = array_filter($validated['items'], static fn (array $item): bool => $item['enabled']);
                if ($visible === []) $blockers[] = 'Add at least one enabled navigation link before submitting this menu.';
                if (count($visible) < 2 && $record->location === 'header') $warnings[] = 'The header currently contains fewer than two visible links.';
            } catch (ValidationException $error) {
                foreach ($error->errors() as $messages) array_push($blockers, ...$messages);
            }
        } elseif ($kind === 'setting') {
            try {
                CmsSiteConfiguration::settings(is_array($revision->content) ? $revision->content : []);
            } catch (ValidationException $error) {
                foreach ($error->errors() as $messages) array_push($blockers, ...$messages);
            }
            if (empty($revision->content['seo_description'])) $warnings[] = 'Consider adding the default search description.';
        } else {
            $blockers[] = 'Unsupported editorial content type.';
        }

        $blockers = array_values(array_unique($blockers));
        $warnings = array_values(array_unique($warnings));
        $isLatest = (int) $record->revisions()->max('revision_number') === (int) $revision->revision_number;
        $isPublic = (int) ($record->published_revision_id ?? 0) === (int) $revision->getKey()
            && $record->published_at !== null && $record->published_at->lte(now());

        return [
            'ready' => $blockers === [],
            'label' => $blockers !== [] ? 'Needs fixes' : ($warnings !== [] ? 'Review recommended' : 'Checks passed'),
            'blockers' => $blockers,
            'warnings' => $warnings,
            'is_latest' => $isLatest,
            'is_public' => $isPublic,
        ];
    }

    /** @param list<string> $blockers */
    private function checkMedia(mixed $id, array &$blockers): void
    {
        if (!$id) return;
        $asset = CmsMediaAsset::query()->with(['latestMetadata', 'latestLifecycleEvent'])->find($id);
        if ($asset === null) {
            $blockers[] = 'The referenced media-library image is missing.';
            return;
        }
        if ($asset->isTrashed()) {
            $blockers[] = 'Restore the featured image from Trash before submitting.';
            return;
        }
        if (!app(EditorialMediaMetadata::class)->isReady($asset)) $blockers[] = 'Review the featured image description in Media library.';
        if (!Storage::disk(EditorialMediaLibrary::DISK)->exists($asset->storage_path)) $blockers[] = 'The featured image file is missing from private storage.';
    }
}
