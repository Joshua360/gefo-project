<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsContentReviewEvent;
use App\Modules\PublicPortal\Services\Cms\{BannerDraftService,CmsContentReviewWorkflow,DraftContentService,LocalPublicationService,SiteConfigurationDraftService};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

/** Destructive RefreshDatabase cases are forbidden outside disposable local PostgreSQL. */
final class CmsContentReviewWorkflowPhase9Test extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = DB::connection();
        if (!app()->environment('testing') || $db->getDriverName() !== 'pgsql'
            || !in_array($db->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
            || $db->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Phase 9 tests require the isolated local PostgreSQL database gef_platform_test.');
        }
    }

    private function admin(bool $allowed = true): User
    {
        config(['gef_demo_auth.cms_admin_emails' => ['phase9-editor@example.test']]);
        return User::query()->create([
            'name' => 'CMS Editorial Tester',
            'email' => $allowed ? 'phase9-editor@example.test' : 'phase9-outsider@example.test',
            'password' => Hash::make('Local-phase9-password!'),
        ]);
    }

    /** @return array{article:object,banner:object,menu:object,setting:object} */
    private function fixtures(User $actor): array
    {
        return [
            'article' => app(DraftContentService::class)->createArticle($actor, 'phase9-news', [
                'title' => 'GEF field update', 'summary' => 'Local editorial summary',
                'body' => 'This is the draft news article body.',
            ]),
            'banner' => app(BannerDraftService::class)->create($actor, 'phase9-banner', [
                'title' => 'Restoring watersheds', 'summary' => 'Local banner content',
                'image_key' => 'forest', 'image_alt' => 'Forest landscape conservation illustration',
                'sort_order' => 10, 'enabled' => true,
            ]),
            'menu' => app(SiteConfigurationDraftService::class)->createMenu($actor, 'header', [
                'items' => [
                    ['label' => 'About GEF', 'target' => 'about', 'enabled' => true, 'new_tab' => false],
                    ['label' => 'Projects', 'target' => 'projects', 'enabled' => true, 'new_tab' => false],
                ],
            ]),
            'setting' => app(SiteConfigurationDraftService::class)->createSettings($actor, [
                'site_name' => 'GEF Editorial Test', 'seo_description' => 'Local test website configuration.',
            ]),
        ];
    }

    public function test_each_content_family_requires_exact_revision_approval_when_opted_in(): void
    {
        $actor = $this->admin();
        $records = $this->fixtures($actor);
        $reviews = app(CmsContentReviewWorkflow::class);
        $releases = app(LocalPublicationService::class);
        config(['gef_cms.require_editorial_approval' => true]);

        foreach ($records as $kind => $record) {
            $revision = $record->latestRevision;
            $this->assertSame('not_submitted', $reviews->state($revision)['status']);
            try {
                $releases->release($actor, $kind, $record->id, $revision->id, 0);
                $this->fail($kind.' published without review.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('release', $exception->errors());
            }
            $this->assertNull($record->fresh()->published_revision_id);
            $submitted = $reviews->act($actor, $kind, $record->id, $revision->id, 0, 'submit', 'Please review.');
            $this->assertSame('submitted', $submitted->action);
            $this->assertNull($record->fresh()->published_revision_id, 'Review must never publish.');
            $approved = $reviews->act($actor, $kind, $record->id, $revision->id, $submitted->id, 'approve', 'Checked locally.');
            $this->assertSame('approved', $approved->action);
            $this->assertTrue($reviews->approved($revision->fresh()));
            $releases->release($actor, $kind, $record->id, $revision->id, 0);
            $this->assertSame((int) $revision->id, (int) $record->fresh()->published_revision_id);
            $this->assertDatabaseHas('cms_content_review_events', [
                'kind' => $kind, $kind.'_revision_id' => $revision->id,
                'action' => 'approved', 'actor_id' => $actor->id,
            ]);
        }
    }

    public function test_new_article_revision_cannot_inherit_approval_or_replace_published_content(): void
    {
        $actor = $this->admin();
        $article = app(DraftContentService::class)->createArticle($actor, 'updated-news', [
            'title' => 'Original news', 'body' => 'Original article body.',
        ]);
        $original = $article->latestRevision;
        $reviews = app(CmsContentReviewWorkflow::class);
        $submitted = $reviews->act($actor, 'article', $article->id, $original->id, 0, 'submit', null);
        $reviews->act($actor, 'article', $article->id, $original->id, $submitted->id, 'approve', null);
        config(['gef_cms.require_editorial_approval' => true]);
        app(LocalPublicationService::class)->release($actor, 'article', $article->id, $original->id, 0);

        $new = app(DraftContentService::class)->reviseArticle($actor, $article, 1, [
            'title' => 'Revised news', 'body' => 'Revised article body.',
        ]);
        $this->assertSame('not_submitted', $reviews->state($new)['status']);
        try {
            app(LocalPublicationService::class)->release($actor, 'article', $article->id, $new->id, $original->id);
            $this->fail('An approval for an earlier article revision was reused.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('release', $exception->errors());
        }
        $this->assertSame((int) $original->id, (int) $article->fresh()->published_revision_id);
        $this->assertSame('Original news', $article->fresh()->publishedRevision->title);
    }

    public function test_stale_decisions_and_requested_changes_require_new_revision(): void
    {
        $actor = $this->admin();
        $banner = app(BannerDraftService::class)->create($actor, 'feedback-banner', [
            'title' => 'Watershed initiative', 'image_key' => 'forest',
            'image_alt' => 'Landscape with protected mature trees', 'sort_order' => 1, 'enabled' => true,
        ]);
        $rev = $banner->latestRevision;
        $reviews = app(CmsContentReviewWorkflow::class);
        $submitted = $reviews->act($actor, 'banner', $banner->id, $rev->id, 0, 'submit', null);
        foreach ([
            fn () => $reviews->act($actor, 'banner', $banner->id, $rev->id, 0, 'approve', null),
            fn () => $reviews->act($actor, 'banner', $banner->id, $rev->id, $submitted->id, 'request_changes', ''),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Unsafe review decision was accepted.');
            } catch (ValidationException $exception) {
                $this->assertTrue(isset($exception->errors()['review']) || isset($exception->errors()['note']));
            }
        }
        $decision = $reviews->act($actor, 'banner', $banner->id, $rev->id, $submitted->id, 'request_changes', 'Replace the headline.');
        $this->assertSame('changes_requested', $decision->action);
        try {
            $reviews->act($actor, 'banner', $banner->id, $rev->id, $decision->id, 'submit', null);
            $this->fail('Returned revision was submitted again without a new draft.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('review', $exception->errors());
        }
        $new = app(BannerDraftService::class)->revise($actor, $banner, 1, [
            'title' => 'New headline', 'image_key' => 'forest',
            'image_alt' => 'Landscape with protected mature trees', 'sort_order' => 1, 'enabled' => true,
        ]);
        $this->assertSame('not_submitted', $reviews->state($new)['status']);
    }

    public function test_private_history_form_authentication_and_editor_permission(): void
    {
        $actor = $this->admin();
        $article = app(DraftContentService::class)->createArticle($actor, 'history-article', [
            'title' => 'Draft news', 'body' => 'Saved article body.',
        ]);
        $history = route('gef.cms.articles.history', ['article' => $article->id]);
        $this->get($history)->assertRedirect(route('login'));
        $this->actingAs($this->admin(false), 'web')->get($history)->assertForbidden();
        $this->actingAs($actor, 'web')->get($history)->assertOk()->assertSee('Editorial handoff')
            ->assertSee('Submit revision for review');
        $this->post(route('gef.cms.content.review', ['kind' => 'article', 'record' => $article->id]), [
            'action' => 'submit', 'revision_id' => $article->latestRevision->id,
            'expected_event_id' => 0, 'note' => 'New article for review.',
        ])->assertRedirect();
        $this->get($history)->assertOk()->assertSee('New article for review.')
            ->assertSee('Decision history for this revision');
        $this->assertDatabaseCount('cms_content_review_events', 1);
    }

    public function test_invalid_draft_can_be_saved_but_cannot_be_submitted_for_review(): void
    {
        $actor = $this->admin();
        $menu = app(SiteConfigurationDraftService::class)->createMenu($actor, 'footer', ['items' => []]);
        $rev = $menu->latestRevision;
        $this->assertNull($menu->published_revision_id);
        try {
            app(CmsContentReviewWorkflow::class)->act($actor, 'menu', $menu->id, $rev->id, 0, 'submit', null);
            $this->fail('Empty navigation draft was submitted for approval.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('review', $exception->errors());
        }
        $this->assertDatabaseCount('cms_content_review_events', 0);
    }

    public function test_unapproved_current_publication_can_still_be_withdrawn_safely(): void
    {
        // Simulate a legacy publication before the optional approval gate was enabled.
        // Never rely on a developer's local .env default for this test scenario.
        config(['gef_cms.require_editorial_approval' => false]);
        $actor = $this->admin();
        $article = app(DraftContentService::class)->createArticle($actor, 'prior-published-news', [
            'title' => 'Previously published article', 'body' => 'Previously published body.',
        ]);
        $revision = $article->latestRevision;
        app(LocalPublicationService::class)->release($actor, 'article', $article->id, $revision->id, 0);
        $this->assertSame((int) $revision->id, (int) $article->fresh()->published_revision_id);
        config(['gef_cms.require_editorial_approval' => true]);
        // Withdrawal must not be blocked by a newly enabled approval rule.
        app(LocalPublicationService::class)->release($actor, 'article', $article->id, $revision->id, $revision->id, true);
        $this->assertNull($article->fresh()->published_revision_id);
        $this->assertNull($article->fresh()->published_at);
    }

    public function test_review_event_rows_are_append_only_and_cannot_point_to_the_wrong_record(): void
    {
        $actor = $this->admin();
        $records = $this->fixtures($actor);
        $article = $records['article'];
        $otherArticle = app(DraftContentService::class)->createArticle($actor, 'different-owner', [
            'title' => 'Other article', 'body' => 'A separate saved revision.',
        ]);
        $event = app(CmsContentReviewWorkflow::class)->act($actor, 'article', $article->id, $article->latestRevision->id, 0, 'submit', null);
        try {
            DB::transaction(fn () => DB::table('cms_content_review_events')->where('id', $event->id)->update(['note' => 'Changed']));
            $this->fail('The database allowed an editorial audit event to be updated.');
        } catch (QueryException $exception) {
            $this->assertSame('55000', (string) ($exception->errorInfo[0] ?? $exception->getCode()));
        }
        try {
            DB::transaction(fn () => DB::table('cms_content_review_events')->insert([
                'kind' => 'article', 'article_id' => $otherArticle->id,
                'article_revision_id' => $article->latestRevision->id,
                'actor_id' => $actor->id, 'action' => 'submitted', 'created_at' => now(),
            ]));
            $this->fail('A mismatched event owner was accepted.');
        } catch (QueryException $exception) {
            $this->assertSame('23503', (string) ($exception->errorInfo[0] ?? $exception->getCode()));
        }
        $this->assertSame(1, CmsContentReviewEvent::query()->count());
    }
}
