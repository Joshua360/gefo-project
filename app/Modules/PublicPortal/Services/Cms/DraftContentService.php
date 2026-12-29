<?php

namespace App\Modules\PublicPortal\Services\Cms;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsActivityLog;
use App\Modules\PublicPortal\Models\Cms\CmsArticle;
use App\Modules\PublicPortal\Models\Cms\CmsArticleRevision;
use App\Modules\PublicPortal\Models\Cms\CmsCategory;
use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Models\Cms\CmsPageRevision;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Private plain-text and sanitized rich-text drafts. No publication operation. */
final class DraftContentService
{
    public function createPage(User $actor, string $slug, array $content): CmsPage
    {
        $this->authorize($actor);
        $slug = $this->validateSlug($slug, 'cms_pages');
        // A newly created Home page starts with the complete approved template.
        // Existing programmatic legacy home revisions with explicit blocks stay legacy.
        if ($slug === 'home' && empty($content['content_blocks'])) {
            $content['content_blocks'] = HomePageTemplate::defaults();
            $content['template_key'] = HomePageTemplate::KEY;
        }
        if (PortalPageTemplates::keyFor($slug) !== null && empty($content['content_blocks'])) {
            $content['content_blocks'] = PortalPageTemplates::defaults($slug);
            $content['template_key'] = PortalPageTemplates::keyFor($slug);
        }
        $data = $this->validateContent($content, false, $slug);
        $data['content_blocks'] ??= [];

        return DB::transaction(function () use ($actor, $slug, $data): CmsPage {
            $page = new CmsPage;
            $page->forceFill(['slug' => $slug, 'created_by' => $actor->getKey(), 'published_revision_id' => null, 'published_at' => null])->save();
            $this->append($page, $actor, $data, 1, 'draft.created');
            return $page->load('latestRevision');
        });
    }

    public function createArticle(User $actor, string $slug, array $content): CmsArticle
    {
        $this->authorize($actor);
        $data = $this->validateContent($content, true);
        $slug = $this->validateSlug($slug, 'cms_articles');

        return DB::transaction(function () use ($actor, $slug, $data): CmsArticle {
            $article = new CmsArticle;
            $article->forceFill(['slug' => $slug, 'created_by' => $actor->getKey(), 'published_revision_id' => null, 'published_at' => null])->save();
            $this->append($article, $actor, $data, 1, 'draft.created');
            return $article->load('latestRevision');
        });
    }

    public function createCategory(User $actor, string $slug, string $name): CmsCategory
    {
        $this->authorize($actor);
        $slug = $this->validateSlug($slug, 'cms_categories');
        $data = Validator::make(['name' => trim($name)], ['name' => ['required', 'string', 'max:200']])->validate();
        return DB::transaction(function () use ($actor, $slug, $data): CmsCategory {
            $category = new CmsCategory;
            $category->forceFill(['slug' => $slug, 'name' => $data['name']])->save();
            $log = new CmsActivityLog;
            $log->forceFill([
                'actor_id' => $actor->getKey(), 'action' => 'category.created',
                'category_id' => $category->getKey(),
                'details' => ['slug' => $slug, 'name' => $data['name']], 'created_at' => now(),
            ])->save();
            return $category;
        });
    }

    public function revisePage(User $actor, CmsPage $page, int $expectedRevision, array $content): CmsPageRevision
    {
        $this->authorize($actor);
        // Service-level edits without an explicit template preserve the active draft mode.
        $content['template_key'] ??= $page->revisions()->orderByDesc('revision_number')->value('template_key') ?? 'standard';
        $data = $this->validateContent($content, false, $page->slug);
        return DB::transaction(function () use ($actor, $page, $expectedRevision, $data): CmsPageRevision {
            $locked = CmsPage::query()->lockForUpdate()->findOrFail($page->getKey());
            $number = $this->nextRevision($locked, $expectedRevision);
            $previous = $locked->revisions()->where('revision_number', $expectedRevision)->firstOrFail();
            $data['content_blocks'] ??= $previous->content_blocks;
            $data['template_key'] ??= $previous->template_key ?? 'standard';
            return $this->append($locked, $actor, $data, $number, 'draft.revised');
        });
    }

    public function reviseArticle(User $actor, CmsArticle $article, int $expectedRevision, array $content): CmsArticleRevision
    {
        $this->authorize($actor);
        $data = $this->validateContent($content, true);
        return DB::transaction(function () use ($actor, $article, $expectedRevision, $data): CmsArticleRevision {
            $locked = CmsArticle::query()->lockForUpdate()->findOrFail($article->getKey());
            $number = $this->nextRevision($locked, $expectedRevision);
            return $this->append($locked, $actor, $data, $number, 'draft.revised');
        });
    }

    private function nextRevision(CmsPage|CmsArticle $record, int $expected): int
    {
        $current = (int) $record->revisions()->max('revision_number');
        if ($current !== $expected || $current < 1) {
            throw ValidationException::withMessages(['revision' => 'This content has changed. Reload the latest revision before editing.']);
        }
        return $current + 1;
    }

    private function append(CmsPage|CmsArticle $record, User $actor, array $data, int $number, string $action): CmsPageRevision|CmsArticleRevision
    {
        $isPage = $record instanceof CmsPage;
        $revision = $isPage ? new CmsPageRevision : new CmsArticleRevision;
        $revision->forceFill(array_merge($data, [
            $isPage ? 'page_id' : 'article_id' => $record->getKey(),
            'revision_number' => $number,
            'created_by' => $actor->getKey(),
            'created_at' => now(),
        ]))->save();

        $log = new CmsActivityLog;
        $log->forceFill([
            'actor_id' => $actor->getKey(),
            'action' => $action,
            'page_revision_id' => $isPage ? $revision->getKey() : null,
            'article_revision_id' => $isPage ? null : $revision->getKey(),
            'details' => ['revision_number' => $number],
            'created_at' => now(),
        ])->save();

        // Update the content identity timestamp, never its publication pointer.
        $record->touch();
        return $revision;
    }

    private function authorize(User $actor): void
    {
        if (!CmsAccess::enabled() || ! $actor->exists) {
            throw new AuthorizationException('CMS administration is not available.');
        }
        // Resolve a fresh account so an unsaved change to email cannot bypass the gate.
        $current = User::query()->find($actor->getKey());
        if ($current === null) {
            throw new AuthorizationException('An existing user account is required.');
        }
        Gate::forUser($current)->authorize('gef-demo-cms');
    }

    private function validateSlug(string $slug, string $table): string
    {
        $data = Validator::make(['slug' => $slug], [
            'slug' => ['required', 'string', 'max:160', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', Rule::unique($table, 'slug')],
        ])->validate();
        return $data['slug'];
    }

    private function validateContent(array $content, bool $article, string $slug = ''): array
    {
        // Explicit fields only. A caller cannot inject publication, actor, or revision values.
        $input = [
            'title' => is_string($content['title'] ?? null) ? trim($content['title']) : ($content['title'] ?? null),
            'summary' => $content['summary'] ?? null,
            'body' => $content['body'] ?? ($article ? null : ''),
            'body_format' => $content['body_format'] ?? 'plain',
        ];
        $rules = [
            'title' => ['required', 'string', 'max:200'],
            'summary' => ['nullable', 'string', 'max:1000'],
            'body' => [$article ? 'required' : 'nullable', 'string', 'max:500000'],
            'body_format' => ['required', Rule::in(['plain', 'html'])],
        ];
        if ($article) {
            $input['category_id'] = $content['category_id'] ?? null;
            $input['media_asset_id'] = $content['media_asset_id'] ?? null;
            $rules['category_id'] = ['nullable', 'integer', 'exists:cms_categories,id'];
            $rules['media_asset_id'] = ['nullable', 'integer', new AvailableMediaAsset()];
        }
        $data = Validator::make($input, $rules)->validate();
        if ($article) {
            // Snapshot the reviewed description in each article revision. Later media
            // corrections cannot silently change an already-published article.
            $asset = !empty($data['media_asset_id'])
                ? CmsMediaAsset::query()->with('latestMetadata')->findOrFail($data['media_asset_id'])
                : null;
            $data['media_image_alt'] = $asset ? app(EditorialMediaMetadata::class)->current($asset)['alt_text'] : null;
        }
        $data['body'] ??= '';
        if ($data['body_format'] === 'html') {
            // Page introductions may be empty when approved sections carry the content.
            // An empty RichEditor can submit <p><br></p> or non-breaking spaces.
            $clean = CmsBody::sanitize($data['body']);
            $readable = html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (! $article && preg_match('/[^\p{Z}\s\x{200B}\x{FEFF}]/u', $readable) !== 1) {
                $data['body'] = '';
            } else {
                $data['body'] = CmsBody::validateHtml($clean);
            }
        }
        if (! $article) {
            $template = $content['template_key'] ?? 'standard';
            if (! in_array($template, ['standard', HomePageTemplate::KEY, ...array_values(PortalPageTemplates::KEYS)], true)
                || ($template === HomePageTemplate::KEY && $slug !== 'home')
                || (PortalPageTemplates::slugFor($template) !== null && PortalPageTemplates::slugFor($template) !== $slug)) {
                throw ValidationException::withMessages(['content_blocks' => 'Unsupported page template.']);
            }
            $data['template_key'] = $template;
            if (array_key_exists('content_blocks', $content)) {
                $data['content_blocks'] = CmsBlockContent::validate($content['content_blocks'], $slug);
                if ($template !== HomePageTemplate::KEY) {
                    foreach ($data['content_blocks'] as $block) {
                        if (in_array($block['type'], HomePageTemplate::TYPES, true)) {
                            throw ValidationException::withMessages(['content_blocks' => 'Choose the Home template for homepage-specific sections.']);
                        }
                        if (in_array($block['type'], PortalPageTemplates::TYPES, true) && $template !== PortalPageTemplates::keyFor($slug)) {
                            throw ValidationException::withMessages(['content_blocks' => 'Choose the matching GEF page template for its native sections.']);
                        }
                    }
                }
                // Operational page components remain present exactly once; editors may reorder them.
                $requiredNative = [
                    'cycles' => 'portal_cycles_grid', 'projects' => 'portal_project_directory',
                    'news' => 'portal_news_grid', 'gallery' => 'portal_gallery',
                    'documents' => 'portal_document_directory',
                ];
                if ($template === PortalPageTemplates::keyFor($slug) && isset($requiredNative[$slug])) {
                    $count = count(array_filter($data['content_blocks'],
                        static fn (array $block): bool => $block['type'] === $requiredNative[$slug]));
                    if ($count !== 1) {
                        throw ValidationException::withMessages(['content_blocks' => 'Keep exactly one '.str_replace('_', ' ', $requiredNative[$slug]).' block; it can be reordered or hidden.']);
                    }
                }
            }
        }
        return $data;
    }
}
