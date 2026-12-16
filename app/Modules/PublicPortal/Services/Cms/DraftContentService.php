<?php

namespace App\Modules\PublicPortal\Services\Cms;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsActivityLog;
use App\Modules\PublicPortal\Models\Cms\CmsArticle;
use App\Modules\PublicPortal\Models\Cms\CmsArticleRevision;
use App\Modules\PublicPortal\Models\Cms\CmsCategory;
use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Models\Cms\CmsPageRevision;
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
        $data = $this->validateContent($content, false);
        $slug = $this->validateSlug($slug, 'cms_pages');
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
        $data = $this->validateContent($content, false);
        return DB::transaction(function () use ($actor, $page, $expectedRevision, $data): CmsPageRevision {
            $locked = CmsPage::query()->lockForUpdate()->findOrFail($page->getKey());
            $number = $this->nextRevision($locked, $expectedRevision);
            $data['content_blocks'] ??= $locked->revisions()->where('revision_number', $expectedRevision)->firstOrFail()->content_blocks;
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
        if (! app()->environment(['local', 'testing']) || ! $actor->exists) {
            throw new AuthorizationException('Local CMS administration only.');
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

    private function validateContent(array $content, bool $article): array
    {
        // Explicit fields only. A caller cannot inject publication, actor, or revision values.
        $input = [
            'title' => is_string($content['title'] ?? null) ? trim($content['title']) : ($content['title'] ?? null),
            'summary' => $content['summary'] ?? null,
            'body' => $content['body'] ?? null,
            'body_format' => $content['body_format'] ?? 'plain',
        ];
        $rules = [
            'title' => ['required', 'string', 'max:200'],
            'summary' => ['nullable', 'string', 'max:1000'],
            'body' => ['required', 'string', 'max:500000'],
            'body_format' => ['required', Rule::in(['plain', 'html'])],
        ];
        if ($article) {
            $input['category_id'] = $content['category_id'] ?? null;
            $input['media_asset_id'] = $content['media_asset_id'] ?? null;
            $rules['category_id'] = ['nullable', 'integer', 'exists:cms_categories,id'];
            $rules['media_asset_id'] = ['nullable', 'integer', 'exists:cms_media_assets,id'];
        }
        $data = Validator::make($input, $rules)->validate();
        if ($data['body_format'] === 'html') {
            $data['body'] = CmsBody::validateHtml($data['body']);
        }
        if (! $article && array_key_exists('content_blocks', $content)) {
            $data['content_blocks'] = CmsBlockContent::validate($content['content_blocks']);
        }
        return $data;
    }
}
