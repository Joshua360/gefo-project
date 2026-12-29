<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsActivityLog;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use App\Modules\PublicPortal\Services\Cms\LocalPublicationService;
use App\Modules\PublicPortal\Services\Cms\SiteConfigurationDraftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/** Real PostgreSQL integration tests, prohibited against a non-test database. */
final class CmsAcceptanceAuditPhase11Test extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = DB::connection();
        if (!app()->environment('testing') || $db->getDriverName() !== 'pgsql'
            || !in_array($db->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
            || $db->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Phase 11 acceptance tests require local PostgreSQL gef_platform_test.');
        }
    }

    private function editor(): User
    {
        config([
            'gef_demo_auth.cms_admin_emails' => ['phase11-editor@example.test'],
            'gef_cms.require_editorial_approval' => false,
            'gef_cms.require_page_review_approval' => false,
        ]);
        return User::query()->create([
            'name' => 'Local CMS acceptance editor',
            'email' => 'phase11-editor@example.test',
            'password' => Hash::make('Local acceptance test password 2026!'),
        ]);
    }

    public function test_local_audit_warns_for_missing_default_pages_and_strict_mode_can_fail(): void
    {
        $this->assertSame(0, Artisan::call('gef:cms:acceptance', ['--details' => true]));
        $this->assertStringContainsString('home uses the portal fallback', Artisan::output());
        $this->assertSame(1, Artisan::call('gef:cms:acceptance', ['--strict' => true]));
        $this->assertSame(0, CmsActivityLog::query()->count());
    }

    public function test_audit_never_publishes_a_private_newer_draft_or_changes_audit_history(): void
    {
        $actor = $this->editor();
        $service = app(DraftContentService::class);
        $page = $service->createPage($actor, 'phase11-approval-audit', [
            'title' => 'Public page', 'summary' => 'Summary', 'body' => 'Published content.',
        ]);
        $published = $page->latestRevision;
        app(LocalPublicationService::class)->release($actor, 'page', $page->id, $published->id, 0);
        $newDraft = $service->revisePage($actor, $page, 1, [
            'title' => 'Private revision', 'summary' => 'Private summary', 'body' => 'New draft text.',
        ]);
        $beforeAudit = CmsActivityLog::query()->count();
        $beforeRevisions = $page->revisions()->count();

        $this->assertSame(0, Artisan::call('gef:cms:acceptance', ['--details' => true]));
        $this->assertStringContainsString('A newer private draft exists', Artisan::output());
        $this->assertSame((int) $published->id, (int) $page->fresh()->published_revision_id);
        $this->assertNotSame((int) $newDraft->id, (int) $page->fresh()->published_revision_id);
        $this->assertSame($beforeAudit, CmsActivityLog::query()->count());
        $this->assertSame($beforeRevisions, $page->revisions()->count());
    }

    public function test_published_menu_with_link_to_unpublished_custom_page_is_flagged(): void
    {
        $actor = $this->editor();
        app(DraftContentService::class)->createPage($actor, 'phase11-draft-link', [
            'title' => 'Unpublished linked page', 'body' => 'A private draft.',
        ]);
        $menu = app(SiteConfigurationDraftService::class)->createMenu($actor, 'header', [
            'items' => [
                ['label' => 'About', 'target' => 'about', 'enabled' => true, 'new_tab' => false],
                ['label' => 'Draft page', 'target' => 'page', 'page_slug' => 'phase11-draft-link', 'enabled' => true, 'new_tab' => false],
            ],
        ]);
        app(LocalPublicationService::class)->release($actor, 'menu', $menu->id, $menu->latestRevision->id, 0);

        $this->assertSame(0, Artisan::call('gef:cms:acceptance', ['--details' => true]));
        $this->assertStringContainsString('A custom-page navigation link is hidden', Artisan::output());
        $this->assertSame(1, Artisan::call('gef:cms:acceptance', ['--strict' => true]));
        $this->assertNotNull($menu->fresh()->published_revision_id);
    }

    public function test_cms_publication_and_review_routes_use_current_permissions(): void
    {
        $release = Route::getRoutes()->getByName('gef.cms.release');
        $this->assertNotNull($release);
        $this->assertSame(['POST'], $release->methods());
        $this->assertContains('can:gef-cms-publish', $release->gatherMiddleware());
        $this->assertContains('throttle:10,1', $release->gatherMiddleware());
        foreach (['gef.cms.pages.review', 'gef.cms.content.review'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route);
            $this->assertSame(['POST'], $route->methods());
            $this->assertContains('can:gef-demo-cms', $route->gatherMiddleware());
            $this->assertContains('throttle:15,1', $route->gatherMiddleware());
        }
    }
}
