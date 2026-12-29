<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Services\Cms\CmsPageEditorialReview;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use App\Modules\PublicPortal\Services\Cms\LocalPublicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class CmsPageEditorialAcceptancePhase7Test extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = DB::connection();
        if (!app()->environment('testing') || $db->getDriverName() !== 'pgsql'
            || !in_array($db->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
            || $db->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Phase 7 CMS acceptance tests require the isolated local gef_platform_test database.');
        }
    }

    private function editor(): User
    {
        config(['gef_demo_auth.cms_admin_emails' => ['cms-quality@example.test']]);
        return User::query()->create([
            'name' => 'Quality editor', 'email' => 'cms-quality@example.test',
            'password' => Hash::make('A-long-local-test-password!'),
        ]);
    }

    public function test_all_nine_default_page_templates_have_reviewable_drafts(): void
    {
        $user = $this->editor();
        $creator = app(DraftContentService::class);
        $reviewer = app(CmsPageEditorialReview::class);
        foreach (['home', 'about', 'cycles', 'projects', 'news', 'gallery', 'documents', 'community', 'contact'] as $slug) {
            $page = $creator->createPage($user, $slug, [
                'title' => 'GEF '.ucfirst($slug),
                'summary' => 'Approved description for '.$slug,
                'body' => 'Approved description for the '.$slug.' portal page.',
            ]);
            $review = $reviewer->inspect($page, $page->latestRevision);
            $this->assertTrue($review['ready'], $slug.': '.implode(' ', $review['blockers']));
            $this->assertNull($page->published_revision_id);
            app(LocalPublicationService::class)->release(
                $user, 'page', $page->id, $page->latestRevision->id, 0
            );
            $this->assertNotNull($page->fresh()->published_revision_id);
            $publicUrl = app(\App\Modules\PublicPortal\Services\Cms\PublishedPortalContent::class)->pageUrl($slug);
            $this->get($publicUrl)->assertOk();
        }
        $this->actingAs($user, 'web')->get(route('gef.cms.pages.history', ['page' => CmsPage::where('slug', 'home')->firstOrFail()]))
            ->assertOk()->assertSee('Editorial checklist')->assertSee('Checks passed');

        $this->assertSame(0, Artisan::call('gef:cms:page-audit'));
    }

    public function test_custom_page_cannot_publish_empty_draft_but_can_publish_repaired_revision(): void
    {
        $user = $this->editor();
        $creator = app(DraftContentService::class);
        $page = $creator->createPage($user, 'quality-case', ['title' => 'Quality case', 'summary' => '', 'body' => '']);
        $result = app(CmsPageEditorialReview::class)->inspect($page, $page->latestRevision);
        $this->assertFalse($result['ready']);
        $this->assertNotEmpty($result['blockers']);

        $this->actingAs($user, 'web')->get(route('gef.cms.pages.history', ['page' => $page]))
            ->assertOk()->assertSee('Needs fixes')->assertSee('Fix before publishing');
        try {
            app(LocalPublicationService::class)->release($user, 'page', $page->id, $page->latestRevision->id, 0);
            $this->fail('The empty draft should not publish.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('release', $exception->errors());
        }
        $this->assertNull($page->fresh()->published_revision_id);

        $revision = $creator->revisePage($user, $page, 1, [
            'title' => 'Quality case', 'summary' => 'Reviewed summary', 'body' => 'Approved content.',
        ]);
        $page->refresh()->load('latestRevision');
        $this->assertTrue(app(CmsPageEditorialReview::class)->inspect($page, $revision)['ready']);
        app(LocalPublicationService::class)->release($user, 'page', $page->id, $revision->id, 0);
        $this->assertSame((int) $revision->id, (int) $page->fresh()->published_revision_id);
        $this->get('/portal/pages/quality-case')->assertOk()->assertSee('Approved content.');
    }
}
