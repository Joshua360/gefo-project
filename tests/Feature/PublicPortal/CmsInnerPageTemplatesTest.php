<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Services\Cms\CmsBlockContent;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use App\Modules\PublicPortal\Services\Cms\LocalPublicationService;
use App\Modules\PublicPortal\Services\Cms\PortalPageTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class CmsInnerPageTemplatesTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = DB::connection();
        if (!app()->environment('testing') || $db->getDriverName() !== 'pgsql'
            || !in_array($db->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
            || $db->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Inner-page CMS tests require local gef_platform_test PostgreSQL.');
        }
    }

    private function admin(): User
    {
        config(['gef_demo_auth.cms_admin_emails' => ['inner-pages-editor@example.test']]);
        return User::query()->create(['name' => 'Inner-page editor',
            'email' => 'inner-pages-editor@example.test', 'password' => Hash::make('Long-demo-test-password!')]);
    }

    private function publish(User $user, $page): void
    {
        $page = $page->fresh();
        app(LocalPublicationService::class)->release(
            $user, 'page', $page->id, $page->latestRevision->id, (int) $page->published_revision_id
        );
    }

    public function test_all_eight_default_pages_start_with_a_specialized_unpublished_template(): void
    {
        $user = $this->admin();
        foreach (PortalPageTemplates::KEYS as $slug => $key) {
            $page = app(DraftContentService::class)->createPage($user, $slug,
                ['title' => ucfirst($slug), 'body' => 'Draft-only introduction '.$slug]);
            $revision = $page->latestRevision;
            $this->assertSame($key, $revision->template_key);
            $this->assertSame(array_column(PortalPageTemplates::defaults($slug), 'type'),
                array_column($revision->content_blocks, 'type'));
            $this->assertNull($page->published_revision_id);
            $this->get(app(\App\Modules\PublicPortal\Services\Cms\PublishedPortalContent::class)->pageUrl($slug))
                ->assertOk()->assertDontSee('Draft-only introduction '.$slug);
        }
    }

    public function test_reordered_blocks_and_generic_content_remain_private_until_publication(): void
    {
        $admin = $this->admin();
        $drafts = app(DraftContentService::class);
        $page = $drafts->createPage($admin, 'about', ['title' => 'About', 'body' => 'Public intro']);
        $this->publish($admin, $page);
        $blocks = $page->latestRevision->content_blocks;
        $blocks[0]['data']['heading'] = 'Changed editorial headline';
        $blocks[] = ['type' => 'youtube', 'data' => [
            'heading' => 'Safely embedded video', 'youtube_url' => 'https://youtu.be/abcdefghijk', 'visible' => true,
        ]];
        $blocks = [$blocks[1], $blocks[0], ...array_slice($blocks, 2)];
        $drafts->revisePage($admin, $page, 1,
            ['title' => 'About updated', 'body' => 'Public intro', 'content_blocks' => $blocks]);
        $this->get('/portal/about')->assertOk()->assertDontSee('Changed editorial headline')
            ->assertDontSee('Safely embedded video');
        $preview = route('gef.cms.pages.full-preview', ['page' => $page->id]);
        $this->get($preview)->assertRedirect(route('login'));
        $this->actingAs($admin, 'web')->get($preview)->assertOk()->assertSee('Changed editorial headline')
            ->assertSee('Safely embedded video')->assertSee('PRIVATE DRAFT PREVIEW')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->publish($admin, $page);
        $response = $this->get('/portal/about')->assertOk()->assertSee('Changed editorial headline')
            ->assertSee('Safely embedded video');
        $this->assertLessThan(strpos($response->getContent(), 'Changed editorial headline'),
            strpos($response->getContent(), 'Discover, understand and engage'));
    }

    public function test_unapproved_native_sections_cannot_be_used_in_another_page(): void
    {
        $blocks = PortalPageTemplates::defaults('projects');
        $this->expectException(ValidationException::class);
        CmsBlockContent::validate($blocks, 'news');
    }

    public function test_cycle_filtering_directory_and_document_search_are_preserved(): void
    {
        $admin = $this->admin();
        foreach (['cycles', 'projects', 'documents'] as $slug) {
            $page = app(DraftContentService::class)->createPage($admin, $slug,
                ['title' => ucfirst($slug), 'body' => 'Dynamic directory content']);
            $this->publish($admin, $page);
        }
        $this->get('/portal/cycles')->assertOk()->assertSee('GEF-8');
        $this->get('/portal/projects?q=DEMO-001')->assertOk()->assertSee('Search projects');
        $this->get('/portal/documents?q=unknown-query-string')->assertOk()->assertSee('Search documents');
        $this->get('/portal/cycles/GEF-8')->assertOk()->assertSee('Filter projects');
    }
}
