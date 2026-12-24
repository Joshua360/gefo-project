<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsActivityLog;
use App\Modules\PublicPortal\Models\Cms\CmsArticle;
use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Models\Cms\CmsPageRevision;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class CmsContentFoundationTest extends TestCase
{
    use RefreshDatabase;

    // Must run before RefreshDatabase can execute migrate:fresh.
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
        config(['gef_demo_auth.cms_admin_emails' => ['cms-test-admin@example.test']]);
        return User::factory()->withTwoFactor()->create([
            'name' => 'CMS Test Account',
            'email' => $admin ? 'cms-test-admin@example.test' : 'cms-test-member@example.test',
            'password' => Hash::make('Local-test-password!'),
        ]);
    }

    private function service(): DraftContentService
    {
        return app(DraftContentService::class);
    }

    private function content(string $title = 'Sample title'): array
    {
        return ['title' => $title, 'summary' => 'Sample summary', 'body' => 'Sample body.'];
    }

    private function assertDatabaseRejects(string $sqlState, callable $attempt): void
    {
        try {
            // A nested transaction gives PostgreSQL a savepoint so the outer test remains usable.
            DB::transaction($attempt);
        } catch (QueryException $error) {
            $this->assertSame($sqlState, (string) ($error->errorInfo[0] ?? $error->getCode()));
            return;
        }
        $this->fail('Expected PostgreSQL to reject this operation.');
    }

    public function test_create_page_stores_first_draft_and_audit_atomically(): void
    {
        $actor = $this->account();
        $page = $this->service()->createPage($actor, 'sample-page', $this->content());
        $this->assertSame(1, $page->latestRevision->revision_number);
        $this->assertSame('Sample title', $page->latestRevision->title);
        $this->assertNull($page->published_revision_id);
        $this->assertNull($page->published_at);
        $this->assertSame(0, CmsPage::query()->published()->count());
        $this->assertDatabaseHas('cms_activity_logs', [
            'actor_id' => $actor->getKey(), 'action' => 'draft.created',
            'page_revision_id' => $page->latestRevision->getKey(),
        ]);
    }

    public function test_new_revision_preserves_original_and_creates_audit(): void
    {
        $actor = $this->account();
        $page = $this->service()->createPage($actor, 'sample-page', $this->content('Original'));
        $revision = $this->service()->revisePage($actor, $page, 1, $this->content('Revised'));
        $this->assertSame(2, $revision->revision_number);
        $this->assertSame(2, $page->revisions()->count());
        $this->assertSame('Original', $page->revisions()->where('revision_number', 1)->firstOrFail()->title);
        $this->assertSame('Revised', $page->fresh()->latestRevision->title);
        $this->assertDatabaseHas('cms_activity_logs', ['action' => 'draft.revised', 'page_revision_id' => $revision->getKey()]);
    }

    public function test_editing_a_published_page_does_not_replace_public_revision(): void
    {
        $actor = $this->account();
        $page = $this->service()->createPage($actor, 'sample-page', $this->content('Public title'));
        // Simulate an already-published baseline. This is NOT a publication endpoint.
        $page->forceFill(['published_revision_id' => $page->latestRevision->getKey(), 'published_at' => now()->subMinute()])->save();
        $this->service()->revisePage($actor, $page, 1, $this->content('Unpublished title'));
        $public = CmsPage::query()->published()->with('publishedRevision')->findOrFail($page->getKey());
        $this->assertSame('Public title', $public->publishedRevision->title);
        $this->assertSame('Unpublished title', $public->latestRevision->title);
    }

    public function test_stale_revision_is_rejected_without_new_record_or_audit(): void
    {
        $actor = $this->account();
        $page = $this->service()->createPage($actor, 'sample-page', $this->content());
        $this->service()->revisePage($actor, $page, 1, $this->content('Second'));
        try {
            $this->service()->revisePage($actor, $page, 1, $this->content('Stale edit'));
            $this->fail('Stale edit was accepted.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('revision', $error->errors());
        }
        $this->assertSame(2, $page->revisions()->count());
        $this->assertSame(2, CmsActivityLog::query()->count());
    }

    public function test_regular_member_cannot_create_content(): void
    {
        $actor = $this->account(false);
        try {
            $this->service()->createPage($actor, 'blocked-page', $this->content());
            $this->fail('Regular member created a page.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('cms_pages', ['slug' => 'blocked-page']);
        }
    }

    public function test_article_revisions_keep_their_own_category(): void
    {
        $actor = $this->account();
        $service = $this->service();
        $first = $service->createCategory($actor, 'news', 'News');
        $second = $service->createCategory($actor, 'updates', 'Updates');
        $article = $service->createArticle($actor, 'sample-article', $this->content() + ['category_id' => $first->getKey()]);
        $revision = $service->reviseArticle($actor, $article, 1, $this->content('Updated article') + ['category_id' => $second->getKey()]);
        $this->assertSame($second->getKey(), $revision->category->getKey());
        $this->assertSame($first->getKey(), $article->revisions()->where('revision_number', 1)->firstOrFail()->category->getKey());
        $this->assertSame(0, CmsArticle::query()->published()->count());
        $this->assertDatabaseHas('cms_activity_logs', ['action' => 'draft.revised', 'article_revision_id' => $revision->getKey()]);
    }

    public function test_duplicate_slug_is_rejected(): void
    {
        $actor = $this->account();
        $this->service()->createPage($actor, 'sample-page', $this->content());
        $this->expectException(ValidationException::class);
        $this->service()->createPage($actor, 'sample-page', $this->content());
    }

    public function test_publication_and_actor_fields_cannot_be_injected_via_content(): void
    {
        $actor = $this->account();
        $page = $this->service()->createPage($actor, 'sample-page', $this->content() + [
            'published_revision_id' => 9999, 'published_at' => now(), 'created_by' => 9999, 'revision_number' => 99,
        ]);
        $this->assertNull($page->published_revision_id);
        $this->assertSame($actor->getKey(), $page->latestRevision->creator->getKey());
        $this->assertSame(1, $page->latestRevision->revision_number);
    }

    public function test_database_rejects_publication_pointer_from_another_page(): void
    {
        $actor = $this->account();
        $one = $this->service()->createPage($actor, 'first-page', $this->content());
        $two = $this->service()->createPage($actor, 'second-page', $this->content());
        $this->assertDatabaseRejects('23503', fn () => DB::table('cms_pages')->where('id', $one->getKey())->update([
            'published_revision_id' => $two->latestRevision->getKey(), 'published_at' => now(),
        ]));
        $this->assertNull($one->fresh()->published_revision_id);
    }

    public function test_database_rejects_revision_and_audit_mutation(): void
    {
        $actor = $this->account();
        $page = $this->service()->createPage($actor, 'sample-page', $this->content());
        $id = $page->latestRevision->getKey();
        $this->assertDatabaseRejects('55000', fn () => DB::table('cms_page_revisions')->where('id', $id)->update(['title' => 'Tampered']));
        $this->assertDatabaseRejects('55000', fn () => DB::table('cms_activity_logs')->where('page_revision_id', $id)->delete());
        $this->assertSame('Sample title', CmsPageRevision::query()->findOrFail($id)->title);
    }
}
