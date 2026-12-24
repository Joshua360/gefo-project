<?php
namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsArticles\Pages\CreateCmsArticle;
use App\Modules\PublicPortal\Filament\Resources\CmsArticles\Pages\EditCmsArticle;
use App\Modules\PublicPortal\Filament\Resources\CmsCategories\Pages\CreateCmsCategory;
use App\Modules\PublicPortal\Filament\Resources\CmsPages\Pages\EditCmsPage;
use App\Modules\PublicPortal\Models\Cms\CmsArticle;
use App\Modules\PublicPortal\Models\Cms\CmsCategory;
use App\Modules\PublicPortal\Services\Cms\CmsBody;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

final class CmsArticleManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $connection = DB::connection();
        if (! app()->environment('testing')
            || $connection->getDriverName() !== 'pgsql'
            || ! in_array($connection->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
            || $connection->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('CMS tests require local PostgreSQL gef_platform_test; no migration was run.');
        }
    }

    private function account(bool $admin = true): User
    {
        config(['gef_demo_auth.cms_admin_emails' => ['article-admin@example.test']]);
        return User::factory()->withTwoFactor()->create([
            'name' => 'Editorial Test Account',
            'email' => $admin ? 'article-admin@example.test' : 'article-member@example.test',
            'password' => Hash::make('Local-test-password!'),
        ]);
    }

    private function service(): DraftContentService { return app(DraftContentService::class); }

    private function content(string $title = 'News title', ?int $category = null): array
    {
        return ['title' => $title, 'summary' => 'Example summary', 'body' => '<p>Example <strong>news</strong>.</p>', 'category_id' => $category, 'body_format' => 'html'];
    }

    private function panel(User $user): void
    {
        $this->actingAs($user, 'web');
        Filament::setCurrentPanel('admin');
    }

    public function test_category_creation_and_audit_via_filament(): void
    {
        $actor = $this->account();
        $this->panel($actor);
        Livewire::test(CreateCmsCategory::class)->fillForm(['slug' => 'portfolio-updates', 'name' => 'Portfolio updates'])
            ->call('create')->assertHasNoFormErrors();
        $category = CmsCategory::query()->where('slug', 'portfolio-updates')->firstOrFail();
        $this->assertSame('Portfolio updates', $category->name);
        $this->assertDatabaseHas('cms_activity_logs', ['actor_id' => $actor->getKey(), 'action' => 'category.created', 'category_id' => $category->getKey()]);
    }

    public function test_article_creation_saves_formatted_draft_with_category(): void
    {
        $actor = $this->account();
        $category = $this->service()->createCategory($actor, 'news', 'News');
        $this->panel($actor);
        Livewire::test(CreateCmsArticle::class)
            ->fillForm(['slug' => 'new-article', 'title' => 'News title', 'summary' => 'Example summary', 'body' => '<p>Example <strong>news</strong>.</p>', 'category_id' => $category->getKey()])
            ->call('create')->assertHasNoFormErrors();
        $article = CmsArticle::query()->where('slug', 'new-article')->firstOrFail();
        $this->assertSame('html', $article->latestRevision->body_format);
        $this->assertStringContainsString('<strong>news</strong>', $article->latestRevision->body);
        $this->assertSame($category->getKey(), $article->latestRevision->category->getKey());
        $this->assertNull($article->published_revision_id);
        $this->assertDatabaseHas('cms_activity_logs', ['action' => 'draft.created', 'article_revision_id' => $article->latestRevision->getKey()]);
    }

    public function test_edit_creates_revision_and_preserves_public_baseline_and_category(): void
    {
        $actor = $this->account();
        $first = $this->service()->createCategory($actor, 'news', 'News');
        $second = $this->service()->createCategory($actor, 'updates', 'Updates');
        $article = $this->service()->createArticle($actor, 'first', $this->content('Original', $first->getKey()));
        $original = $article->latestRevision->getKey();
        $article->forceFill(['published_revision_id' => $original, 'published_at' => now()->subMinute()])->save();
        $this->panel($actor);
        Livewire::test(EditCmsArticle::class, ['record' => $article->getRouteKey()])
            ->fillForm(['title' => 'Updated title', 'body' => '<p>Updated article.</p>', 'category_id' => $second->getKey()])
            ->call('save')->assertHasNoFormErrors();
        $article->refresh();
        $this->assertSame(2, $article->revisions()->count());
        $this->assertSame($original, $article->published_revision_id);
        $this->assertSame($first->getKey(), $article->publishedRevision->category->getKey());
        $this->assertSame($second->getKey(), $article->latestRevision->category->getKey());
        $this->assertDatabaseHas('cms_activity_logs', ['action' => 'draft.revised', 'article_revision_id' => $article->latestRevision->getKey()]);
    }

    public function test_stale_article_editor_is_rejected(): void
    {
        $actor = $this->account();
        $article = $this->service()->createArticle($actor, 'first', $this->content());
        $this->panel($actor);
        $editor = Livewire::test(EditCmsArticle::class, ['record' => $article->getRouteKey()]);
        $this->service()->reviseArticle($actor, $article, 1, $this->content('Newer edit'));
        $editor->fillForm(['title' => 'Stale edit'])->call('save')->assertHasFormErrors(['body']);
        $this->assertSame(2, $article->revisions()->count());
        $this->assertSame('Newer edit', $article->fresh()->latestRevision->title);
    }

    public function test_duplicate_article_and_category_slugs_are_rejected(): void
    {
        $actor = $this->account();
        $this->service()->createCategory($actor, 'news', 'News');
        $this->service()->createArticle($actor, 'first', $this->content());
        $this->panel($actor);
        Livewire::test(CreateCmsCategory::class)->fillForm(['slug' => 'news', 'name' => 'Another name'])
            ->call('create')->assertHasFormErrors(['slug']);
        Livewire::test(CreateCmsArticle::class)->fillForm(['slug' => 'first', 'title' => 'Duplicate', 'body' => '<p>Body.</p>'])
            ->call('create')->assertHasFormErrors(['slug']);
        $this->assertSame(1, CmsCategory::query()->count());
        $this->assertSame(1, CmsArticle::query()->count());
    }

    public function test_rich_content_sanitizes_before_storage_and_preview(): void
    {
        $actor = $this->account();
        $html = '<h2>Update</h2><p style="position:fixed" onclick="alert(1)"><strong>Safe text</strong> <a href="javascript:alert(1)">Bad link</a></p><img src="https://example.test/private.png"><script>alert(1)</script><iframe src="https://example.test"></iframe>';
        $article = $this->service()->createArticle($actor, 'safe', ['title' => 'Safe preview', 'body' => $html, 'body_format' => 'html']);
        $body = $article->latestRevision->body;
        $this->assertStringContainsString('<strong>Safe text</strong>', $body);
        foreach (['<script', 'onclick=', 'style=', 'javascript:', '<iframe', '<img'] as $unsafe) {
            $this->assertStringNotContainsString($unsafe, $body);
        }
        $this->actingAs($actor, 'web');
        $response = $this->get(route('gef.cms.articles.history', ['article' => $article->getKey(), 'revision' => 1]));
        $response->assertOk()->assertSee('<strong>Safe text</strong>', false)->assertDontSee('<script', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_empty_formatted_body_is_rejected(): void
    {
        $actor = $this->account();
        try {
            $this->service()->createArticle($actor, 'empty', ['title' => 'Empty', 'body' => '<p>&nbsp;</p><script>alert(1)</script>', 'body_format' => 'html']);
            $this->fail('Empty content was accepted.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('body', $error->errors());
        }
        $this->assertDatabaseMissing('cms_articles', ['slug' => 'empty']);
    }

    public function test_legacy_page_literal_text_remains_unchanged_when_editing_with_rich_editor(): void
    {
        $actor = $this->account();
        $page = $this->service()->createPage($actor, 'legacy-page', ['title' => 'Legacy', 'body' => '<b>Literal legacy content</b>']);
        $first = $page->latestRevision;
        $this->assertSame('plain', $first->body_format);
        $this->assertStringContainsString('&lt;b&gt;Literal legacy content&lt;/b&gt;', CmsBody::forEditor($first->body, $first->body_format));
        $this->panel($actor);
        Livewire::test(EditCmsPage::class, ['record' => $page->getRouteKey()])
            ->fillForm(['title' => 'Updated', 'body' => '<p><strong>New formatted content</strong></p>'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('<b>Literal legacy content</b>', $first->fresh()->body);
        $this->assertSame('plain', $first->fresh()->body_format);
        $this->assertSame('html', $page->fresh()->latestRevision->body_format);
        $this->get(route('gef.cms.pages.history', ['page' => $page->getKey(), 'revision' => 1]))
            ->assertOk()->assertSee('<b>Literal legacy content</b>')->assertDontSee('<b>Literal legacy content</b>', false);
    }

    public function test_article_preview_is_private_and_revision_is_scoped(): void
    {
        $actor = $this->account();
        $article = $this->service()->createArticle($actor, 'first', $this->content());
        $other = $this->service()->createArticle($actor, 'other', $this->content());
        $this->service()->reviseArticle($actor, $other, 1, $this->content('Other revision'));
        $url = route('gef.cms.articles.history', ['article' => $article->getKey()]);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($this->account(false), 'web')->get($url)->assertForbidden();
        $this->actingAs($actor, 'web')->get($url)->assertOk();
        $this->get(route('gef.cms.articles.history', ['article' => $article->getKey(), 'revision' => 2]))->assertNotFound();
    }

    public function test_policies_reject_member_and_protect_categories_and_articles_from_deletion(): void
    {
        $actor = $this->account();
        $category = $this->service()->createCategory($actor, 'news', 'News');
        $article = $this->service()->createArticle($actor, 'first', $this->content());
        $member = $this->account(false);
        $this->assertFalse(Gate::forUser($member)->allows('viewAny', CmsArticle::class));
        $this->assertFalse(Gate::forUser($member)->allows('create', CmsCategory::class));
        $this->assertTrue(Gate::forUser($actor)->allows('update', $article));
        $this->assertFalse(Gate::forUser($actor)->allows('delete', $article));
        $this->assertFalse(Gate::forUser($actor)->allows('update', $category));
        $this->assertFalse(Gate::forUser($actor)->allows('delete', $category));
    }
}
