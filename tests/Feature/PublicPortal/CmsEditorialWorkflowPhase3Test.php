<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use App\Modules\PublicPortal\Services\Cms\LocalPublicationService;
use App\Modules\PublicPortal\Services\Cms\PublishedPortalContent;
use App\Modules\PublicPortal\Services\Cms\SiteConfigurationDraftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class CmsEditorialWorkflowPhase3Test extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = DB::connection();
        if (!app()->environment('testing') || $db->getDriverName() !== 'pgsql'
            || !in_array($db->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
            || $db->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Run this test only against local PostgreSQL gef_platform_test.');
        }
    }

    private function editor(): User
    {
        config(['gef_demo_auth.cms_admin_emails' => ['phase3-editor@example.test']]);
        return User::query()->create([
            'name' => 'Phase 3 editor',
            'email' => 'phase3-editor@example.test',
            'password' => Hash::make('Testing-password-with-12-characters!'),
        ]);
    }

    private function section(string $heading = 'A block-managed section'): array
    {
        return [
            'type' => 'text',
            'data' => ['heading' => $heading, 'body' => '<p>Approved editorial copy.</p>', 'visible' => true],
        ];
    }

    private function release(User $actor, string $kind, $record): void
    {
        $record = $record->fresh();
        app(LocalPublicationService::class)->release(
            $actor,
            $kind,
            (int) $record->getKey(),
            (int) $record->latestRevision->getKey(),
            (int) ($record->published_revision_id ?? 0)
        );
    }

    public function test_custom_page_with_blocks_and_no_introduction_is_private_until_publication(): void
    {
        $actor = $this->editor();
        $drafts = app(DraftContentService::class);
        $page = $drafts->createPage($actor, 'climate-stories', [
            'title' => 'Climate Stories',
            'summary' => 'A custom page managed entirely in Filament',
            'body' => '<p><br></p>',
            'body_format' => 'html',
            'content_blocks' => [$this->section()],
        ]);
        $this->assertSame('standard', $page->latestRevision->template_key);
        $this->assertSame('', $page->latestRevision->body);
        $this->get('/portal/pages/climate-stories')->assertNotFound();

        $draftPreview = route('gef.cms.pages.full-preview', ['page' => $page->id]);
        $this->get($draftPreview)->assertRedirect(route('login'));
        $this->actingAs($actor, 'web')->get($draftPreview)
            ->assertOk()->assertSee('A block-managed section');

        $this->release($actor, 'page', $page);
        $this->get('/portal/pages/climate-stories')->assertOk()
            ->assertSee('Climate Stories')->assertSee('A block-managed section');

        $drafts->revisePage($actor, $page, 1, [
            'title' => 'Climate Stories', 'body' => '', 'body_format' => 'html',
            'content_blocks' => [$this->section('A newer draft section')],
        ]);
        $this->get('/portal/pages/climate-stories')->assertOk()
            ->assertSee('A block-managed section')->assertDontSee('A newer draft section');
        $this->actingAs($actor, 'web')->get($draftPreview)->assertOk()
            ->assertSee('A newer draft section');
    }

    public function test_navigation_only_exposes_custom_page_after_publication_and_hides_it_after_withdrawal(): void
    {
        $actor = $this->editor();
        $page = app(DraftContentService::class)->createPage($actor, 'climate-stories', [
            'title' => 'Climate Stories', 'body' => '', 'content_blocks' => [$this->section()],
        ]);
        $menu = app(SiteConfigurationDraftService::class)->createMenu($actor, 'header', [
            'items' => [[
                'label' => 'Climate Stories', 'target' => 'page', 'page_slug' => 'climate-stories',
                'external_url' => null, 'enabled' => true, 'new_tab' => false,
            ]],
        ]);
        $this->release($actor, 'menu', $menu);
        $this->assertSame([], app(PublishedPortalContent::class)->menu('header'));

        $this->release($actor, 'page', $page);
        $items = app(PublishedPortalContent::class)->menu('header');
        $this->assertCount(1, $items);
        $this->assertSame(route('gef.portal.pages.show', ['slug' => 'climate-stories']), $items[0]['url']);
        $this->get('/portal')->assertOk()->assertSee('/portal/pages/climate-stories', false);

        $page = $page->fresh();
        app(LocalPublicationService::class)->release($actor, 'page', $page->id,
            $page->latestRevision->id, (int) $page->published_revision_id, true);
        $this->assertSame([], app(PublishedPortalContent::class)->menu('header'));
        $this->get('/portal/pages/climate-stories')->assertNotFound();
    }

    public function test_invalid_custom_page_target_cannot_be_saved(): void
    {
        $actor = $this->editor();
        foreach (['does-not-exist', 'about'] as $slug) {
            try {
                app(SiteConfigurationDraftService::class)->createMenu($actor, 'header', [
                    'items' => [[
                        'label' => 'Invalid destination', 'target' => 'page', 'page_slug' => $slug,
                        'external_url' => null, 'enabled' => true, 'new_tab' => false,
                    ]],
                ]);
                $this->fail('An invalid CMS navigation page was accepted: '.$slug);
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('items', $exception->errors());
            }
        }
    }

    public function test_empty_page_can_be_saved_as_a_draft_but_cannot_be_published(): void
    {
        $actor = $this->editor();
        $page = app(DraftContentService::class)->createPage($actor, 'unfinished-page', [
            'title' => 'Unfinished', 'body' => '', 'body_format' => 'html', 'content_blocks' => [],
        ]);
        $this->assertNull($page->published_revision_id);
        $this->expectException(ValidationException::class);
        $this->release($actor, 'page', $page);
    }

    public function test_history_renders_after_namespaced_view_fix(): void
    {
        $actor = $this->editor();
        $page = app(DraftContentService::class)->createPage($actor, 'history-demo', [
            'title' => 'History check', 'body' => 'Page content',
        ]);
        $this->actingAs($actor, 'web')
            ->get(route('gef.cms.pages.history', ['page' => $page->id]))
            ->assertOk()->assertSee('History check');
    }
}
