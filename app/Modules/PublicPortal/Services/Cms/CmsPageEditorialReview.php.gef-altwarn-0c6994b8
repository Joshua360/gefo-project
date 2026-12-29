<?php

namespace App\Modules\PublicPortal\Services\Cms;

use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Models\Cms\CmsPageRevision;
use Illuminate\Support\Facades\Storage;

/**
 * Read-only checks for a SAVED page revision, never the unsaved editor state.
 * Only blockers may prevent release. Warnings require a human editorial review.
 */
final class CmsPageEditorialReview
{
    /** @return array{ready:bool, label:string, blockers:list<string>, warnings:list<string>, visible_sections:int, is_latest:bool, is_public:bool} */
    public function inspect(CmsPage $page, CmsPageRevision $revision): array
    {
        $blockers = [];
        $warnings = [];
        $blocks = $revision->content_blocks ?? [];
        $blocks = is_array($blocks) ? $blocks : [];
        $visible = [];
        $mediaRefs = [];
        $expectedTemplate = $page->slug === 'home'
            ? HomePageTemplate::KEY
            : PortalPageTemplates::keyFor((string) $page->slug);
        $legacy = $expectedTemplate !== null && ($revision->template_key ?? 'standard') !== $expectedTemplate;

        if (trim((string) $revision->title) === '') {
            $blockers[] = 'Add a page title.';
        }

        $intro = html_entity_decode(strip_tags((string) $revision->body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $hasIntroduction = preg_match('/[^\p{Z}\s\x{200B}\x{FEFF}]/u', $intro) === 1;

        foreach ($blocks as $index => $block) {
            if (!is_array($block)) {
                $blockers[] = 'Section '.($index + 1).' has invalid saved data.';
                continue;
            }
            $data = $block['data'] ?? null;
            if (!is_array($data)) {
                $blockers[] = 'Section '.($index + 1).' has invalid saved fields.';
                continue;
            }
            if (($data['visible'] ?? true) === false) {
                continue;
            }
            $visible[] = $block;
            $type = $block['type'] ?? null;
            if (!is_string($type) || !in_array($type, CmsBlockContent::TYPES, true)) {
                $blockers[] = 'Section '.($index + 1).' uses a section type the GEF portal cannot render.';
                continue;
            }

            // Historical page formats are still renderable. Upgrade via the editor
            // before requiring newer GEF block-specific fields.
            if (!$legacy) {
                if (trim((string) ($data['heading'] ?? '')) === '') {
                    $blockers[] = 'Section '.($index + 1).' needs a heading.';
                }
                if (in_array($type, ['hero', 'image_text', 'image', 'home_hero', 'home_cycles', 'portal_intro'], true)
                    && EditorialMediaMetadata::needsReview((string) ($data['image_alt'] ?? ''))) {
                    $warnings[] = 'Section '.($index + 1).' has no reviewed image description. Add it later for accessibility.';
                }
                if ($type === 'youtube' && CmsBlockContent::youtubeEmbedUrl((string) ($data['youtube_url'] ?? '')) === null) {
                    $blockers[] = 'Section '.($index + 1).' needs a valid HTTPS YouTube link.';
                }
                foreach (['cta_target', 'secondary_target'] as $field) {
                    if (!empty($data[$field]) && CmsBlockContent::targetUrl((string) $data[$field]) === null) {
                        $blockers[] = 'Section '.($index + 1).' contains an unapproved page destination.';
                    }
                }
            }

            $id = $data['media_asset_id'] ?? null;
            if (is_int($id) || (is_string($id) && ctype_digit($id))) {
                if ((int) $id > 0) {
                    $mediaRefs[(int) $id][] = $index + 1;
                }
            } elseif ($id !== null && $id !== '') {
                $blockers[] = 'Section '.($index + 1).' has an invalid selected media reference.';
            }
        }

        if (!$hasIntroduction && count($visible) === 0) {
            $blockers[] = 'Add an introduction or at least one visible content section.';
        }
        if (trim((string) $revision->summary) === '') {
            $warnings[] = 'Add a short summary for sharing, search results and editorial context.';
        }
        if ($legacy) {
            $warnings[] = 'This is a legacy layout. Save a new draft using the approved GEF template to make all native sections reorderable.';
        }
        if (preg_match('/\[\s*(?:REVIEW REQUIRED|PLACEHOLDER|TODO)\s*\]/i', (string) $revision->title.' '.(string) $revision->summary.' '.(string) $revision->body) === 1) {
            $warnings[] = 'The page contains editorial placeholder markers; confirm the final copy before publishing.';
        }

        if ($mediaRefs !== []) {
            $media = CmsMediaAsset::query()
                ->with(['latestMetadata', 'latestLifecycleEvent'])
                ->whereIn('id', array_keys($mediaRefs))->get()->keyBy('id');
            $disk = Storage::disk(EditorialMediaLibrary::DISK);
            foreach ($mediaRefs as $id => $positions) {
                $location = 'Section'.(count($positions) > 1 ? 's' : '').' '.implode(', ', $positions);
                $asset = $media->get($id);
                if ($asset === null) {
                    $blockers[] = $location.' references a missing media-library image (#'.$id.').';
                    continue;
                }
                if ($asset->isTrashed()) {
                    $blockers[] = $location.' uses an image in Trash (#'.$id.'). Restore or replace it.';
                    continue;
                }
                if (!app(EditorialMediaMetadata::class)->isReady($asset)) {
                    $warnings[] = $location.' uses an image awaiting alternative-description review (#'.$id.').';
                }
                if (! $disk->exists($asset->storage_path)) {
                    $blockers[] = $location.' uses an image whose original file is missing (#'.$id.').';
                }
            }
        }

        $blockers = array_values(array_unique($blockers));
        $warnings = array_values(array_unique($warnings));
        $label = $blockers !== [] ? 'Needs fixes' : ($warnings !== [] ? 'Review recommended' : 'Checks passed');

        return [
            'ready' => $blockers === [], 'label' => $label,
            'blockers' => $blockers, 'warnings' => $warnings,
            'visible_sections' => count($visible),
            'is_latest' => (int) $revision->revision_number === (int) ($page->latestRevision?->revision_number ?? $revision->revision_number),
            'is_public' => (string) $revision->getKey() === (string) $page->published_revision_id
                && $page->published_at !== null && $page->published_at->lte(now()),
        ];
    }
}
