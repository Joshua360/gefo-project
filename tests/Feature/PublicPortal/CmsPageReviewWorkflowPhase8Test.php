<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsPageReviewEvent;
use App\Modules\PublicPortal\Services\Cms\CmsPageReviewWorkflow;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use App\Modules\PublicPortal\Services\Cms\LocalPublicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class CmsPageReviewWorkflowPhase8Test extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = DB::connection();
        if (!app()->environment('testing') || $db->getDriverName() !== 'pgsql'
            || !in_array($db->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
            || $db->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('CMS Phase 8 tests require isolated local PostgreSQL database gef_platform_test.');
        }
    }

    private function user(): User
    {
        config(['gef_demo_auth.cms_admin_emails' => ['reviewer@example.test']]);
        return User::query()->create([
            'name' => 'Page reviewer', 'email' => 'reviewer@example.test',
            'password' => Hash::make('Local-only-review-password!'),
        ]);
    }

    public function test_approval_is_revision_scoped_and_publication_can_require_it(): void
    {
        $user = $this->user();
        $drafts = app(DraftContentService::class);
        $reviewer = app(CmsPageReviewWorkflow::class);
        $publisher = app(LocalPublicationService::class);
        $page = $drafts->createPage($user, 'editorial-phase8', [
            'title' => 'Review example', 'summary' => 'Editorial summary', 'body' => 'Reviewed portal text.',
        ]);
        $first = $page->latestRevision;
        config(['gef_cms.require_page_review_approval' => true]);

        try {
            $publisher->release($user, 'page', $page->id, $first->id, 0);
            $this->fail('Publication without approval should fail when enabled.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('release', $error->errors());
        }

        $submitted = $reviewer->act($user, $page, $first->id, 0, 'submit', 'Ready for review');
        $this->assertSame('submitted', $submitted->action);
        $approved = $reviewer->act($user, $page, $first->id, $submitted->id, 'approve', 'Checked.');
        $this->assertSame('approved', $approved->action);
        $publisher->release($user, 'page', $page->id, $first->id, 0);
        $this->assertSame((int) $first->id, (int) $page->fresh()->published_revision_id);

        $second = $drafts->revisePage($user, $page, 1, [
            'title' => 'Review example revised', 'summary' => 'New summary', 'body' => 'New editorial text.',
        ]);
        $this->assertSame('not_submitted', $reviewer->state($second)['status']);
        $this->assertFalse($reviewer->approved($second));
        try {
            $publisher->release($user, 'page', $page->id, $second->id, $first->id);
            $this->fail('Approval of previous revision must not approve the new draft.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('release', $error->errors());
        }
        $this->assertSame((int) $first->id, (int) $page->fresh()->published_revision_id);
    }

    public function test_changes_requested_and_stale_review_actions_are_protected(): void
    {
        $user = $this->user();
        $drafts = app(DraftContentService::class);
        $reviewer = app(CmsPageReviewWorkflow::class);
        $page = $drafts->createPage($user, 'feedback-example', [
            'title' => 'Feedback example', 'summary' => 'Summary', 'body' => 'Body text.',
        ]);
        $revision = $page->latestRevision;
        $submission = $reviewer->act($user, $page, $revision->id, 0, 'submit', null);

        try {
            $reviewer->act($user, $page, $revision->id, 0, 'approve', null);
            $this->fail('Stale review event must fail.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('review', $error->errors());
        }
        try {
            $reviewer->act($user, $page, $revision->id, $submission->id, 'request_changes', '');
            $this->fail('Changes requested require a note.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('note', $error->errors());
        }
        $request = $reviewer->act($user, $page, $revision->id, $submission->id, 'request_changes', 'Correct the heading.');
        $this->assertSame('changes_requested', $request->action);
        try {
            $reviewer->act($user, $page, $revision->id, $request->id, 'submit', null);
            $this->fail('Changes requested require a fresh revision.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('review', $error->errors());
        }
        $new = $drafts->revisePage($user, $page, 1, ['title' => 'Fixed heading', 'summary' => 'Summary', 'body' => 'Body text.']);
        $this->assertSame('not_submitted', $reviewer->state($new)['status']);
        $this->assertSame(2, CmsPageReviewEvent::query()->where('page_revision_id', $revision->id)->count());
    }

    public function test_review_history_endpoint_and_authorization_are_present(): void
    {
        $user = $this->user();
        $page = app(DraftContentService::class)->createPage($user, 'form-review', [
            'title' => 'Form example', 'summary' => 'Example summary', 'body' => 'Example content.',
        ]);
        $this->get(route('gef.cms.pages.history', ['page' => $page->id]))->assertRedirect('/login');
        $this->actingAs($user, 'web')->get(route('gef.cms.pages.history', ['page' => $page->id]))
            ->assertOk()->assertSee('Editorial handoff')->assertSee('Submit revision for review');
        $this->post(route('gef.cms.pages.review', ['page' => $page->id]), [
            'revision_id' => $page->latestRevision->id,
            'expected_event_id' => 0, 'action' => 'submit', 'note' => 'Review this page.',
        ])->assertRedirect();
        $this->assertSame(1, CmsPageReviewEvent::query()->where('page_id', $page->id)->count());
        $this->get(route('gef.cms.pages.history', ['page' => $page->id]))
            ->assertOk()->assertSee('Decision history for this revision')->assertSee('Review this page.');
    }
}
