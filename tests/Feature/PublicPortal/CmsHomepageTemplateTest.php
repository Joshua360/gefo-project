<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Services\Cms\CmsBlockContent;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use App\Modules\PublicPortal\Services\Cms\HomePageTemplate;
use App\Modules\PublicPortal\Services\Cms\LocalPublicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class CmsHomepageTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = DB::connection();
        if (! app()->environment('testing') || $db->getDriverName() !== 'pgsql'
            || ! in_array($db->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
            || $db->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Homepage CMS tests only run against local gef_platform_test PostgreSQL.');
        }
    }

    private function editor(bool $admin = true): User
    {
        config(['gef_demo_auth.cms_admin_emails' => ['cms-home-admin@example.test']]);
        return User::query()->create([
            'name' => 'Home editor',
            'email' => $admin ? 'cms-home-admin@example.test' : 'cms-home-member@example.test',
            'password' => Hash::make('Local-testing-password!'),
        ]);
    }

    private function publish(User $editor, $page): void
    {
        $page = $page->fresh();
        app(LocalPublicationService::class)->release(
            $editor, 'page', $page->getKey(), $page->latestRevision->getKey(), (int) $page->published_revision_id
        );
    }

    public function test_new_homepage_starts_with_seven_approved_ordered_sections(): void
    {
        $page = app(DraftContentService::class)->createPage($this->editor(), 'home', [
            'title' => 'Home', 'body' => 'Optional standard-page introduction',
        ]);
        $revision = $page->latestRevision;
        $this->assertSame(HomePageTemplate::KEY, $revision->template_key);
        $this->assertSame(HomePageTemplate::TYPES, array_column($revision->content_blocks, 'type'));
        $this->assertNull($page->published_revision_id);
        $this->get('/portal')->assertOk()->assertDontSee('Optional standard-page introduction');
    }

    public function test_reordering_and_new_blocks_are_private_until_publication(): void
    {
        $editor = $this->editor();
        $service = app(DraftContentService::class);
        $page = $service->createPage($editor, 'home', ['title' => 'Home', 'body' => 'Page introduction']);
        $this->publish($editor, $page);
        $this->get('/portal')->assertSee('Portfolio in numbers')->assertDontSee('New educational video');
        $blocks = $page->latestRevision->content_blocks;
        $blocks[0]['data']['heading'] = 'CMS controlled home hero';
        $blocks[0]['data']['heading_line'] = 'new copy';
        $blocks[] = ['type' => 'youtube', 'data' => [
            'heading' => 'New educational video',
            'youtube_url' => 'https://youtu.be/abcdefghijk',
            'visible' => true,
        ]];
        $blocks = [$blocks[1], $blocks[0], ...array_slice($blocks, 2)];
        $service->revisePage($editor, $page, 1, [
            'title' => 'Home', 'body' => 'Page introduction', 'content_blocks' => $blocks,
        ]);
        $this->assertSame(HomePageTemplate::KEY, $page->fresh()->latestRevision->template_key);
        $this->assertSame('home_stats', $page->fresh()->latestRevision->content_blocks[0]['type']);
        $this->get('/portal')->assertDontSee('CMS controlled home hero')->assertDontSee('New educational video');
        $this->publish($editor, $page);
        $response = $this->get('/portal')->assertOk()->assertSee('CMS controlled home hero')->assertSee('New educational video');
        $this->assertLessThan(strpos($response->getContent(), 'CMS controlled home hero'), strpos($response->getContent(), 'Portfolio in numbers'));
    }

    public function test_full_page_draft_preview_is_private_and_keeps_public_revision_unmodified(): void
    {
        $editor = $this->editor();
        $page = app(DraftContentService::class)->createPage($editor, 'home', ['title' => 'Home', 'body' => 'Home intro']);
        $this->publish($editor, $page);
        $blocks = $page->latestRevision->content_blocks;
        $blocks[0]['data']['heading'] = 'Unpublished edit alpha';
        app(DraftContentService::class)->revisePage($editor, $page, 1, [
            'title' => 'Home', 'body' => 'Home intro', 'content_blocks' => $blocks,
        ]);
        $url = route('gef.cms.pages.full-preview', ['page' => $page->getKey()]);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($this->editor(false), 'web')->get($url)->assertForbidden();
        $this->actingAs($editor, 'web')->get($url)->assertOk()
            ->assertSee('Unpublished edit alpha')->assertSee('PRIVATE DRAFT PREVIEW')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/portal')->assertDontSee('Unpublished edit alpha');
        $this->get(route('gef.cms.pages.full-preview', ['page' => $page->id, 'revision' => 99]))->assertNotFound();
    }

    public function test_legacy_homepage_is_not_automatically_replaced(): void
    {
        $editor = $this->editor();
        $page = app(DraftContentService::class)->createPage($editor, 'home', [
            'title' => 'Legacy homepage', 'body' => 'Legacy body',
            'content_blocks' => [['type' => 'cta', 'data' => [
                'heading' => 'Legacy action', 'body' => 'Legacy details',
                'cta_label' => 'Read more', 'cta_target' => 'about', 'visible' => true,
            ]]],
        ]);
        $this->assertSame('standard', $page->latestRevision->template_key);
        $this->publish($editor, $page);
        $this->get('/portal')->assertOk()->assertSee('Portfolio in numbers')->assertSee('Legacy action');
    }

    public function test_unsafe_video_and_home_sections_on_other_pages_are_rejected(): void
    {
        $this->assertNull(CmsBlockContent::youtubeEmbedUrl('https://www.youtube.com.evil.test/watch?v=abcdefghijk'));
        $this->assertNull(CmsBlockContent::youtubeEmbedUrl('javascript:alert(1)'));
        $this->assertSame('https://www.youtube-nocookie.com/embed/abcdefghijk', CmsBlockContent::youtubeEmbedUrl('https://youtu.be/abcdefghijk'));
        $this->expectException(ValidationException::class);
        app(DraftContentService::class)->createPage($this->editor(), 'about', [
            'title' => 'Invalid', 'body' => 'Invalid',
            'content_blocks' => [HomePageTemplate::defaults()[0]],
        ]);
    }
}
