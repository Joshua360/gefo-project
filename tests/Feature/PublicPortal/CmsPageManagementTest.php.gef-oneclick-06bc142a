<?php
namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsPages\Pages\CreateCmsPage;
use App\Modules\PublicPortal\Filament\Resources\CmsPages\Pages\EditCmsPage;
use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

final class CmsPageManagementTest extends TestCase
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
        config(['gef_demo_auth.cms_admin_emails' => ['page-admin@example.test']]);
        return User::query()->create([
            'name' => 'Page Test Account',
            'email' => $admin ? 'page-admin@example.test' : 'page-member@example.test',
            'password' => Hash::make('Local-test-password!'),
        ]);
    }

    private function content(string $title = 'First title'): array
    {
        return ['title' => $title, 'summary' => 'Example summary', 'body' => 'Example content.'];
    }

    private function page(User $user, string $slug = 'test-page'): CmsPage
    {
        return app(DraftContentService::class)->createPage($user, $slug, $this->content());
    }

    private function panel(User $user): void
    {
        $this->actingAs($user, 'web');
        Filament::setCurrentPanel('admin');
    }

    public function test_filament_creates_persistent_private_draft(): void
    {
        $actor = $this->account();
        $this->panel($actor);
        Livewire::test(CreateCmsPage::class)
            ->fillForm(['slug' => 'new-page'] + $this->content())
            ->call('create')->assertHasNoFormErrors();
        $page = CmsPage::query()->where('slug', 'new-page')->firstOrFail();
        $this->assertSame('First title', $page->latestRevision->title);
        $this->assertSame(1, $page->latestRevision->revision_number);
        $this->assertNull($page->published_revision_id);
        $this->assertDatabaseHas('cms_activity_logs', ['action' => 'draft.created', 'page_revision_id' => $page->latestRevision->getKey()]);
    }

    public function test_filament_publisher_save_appends_revision_and_updates_published_pointer(): void
    {
        $actor = $this->account();
        $page = $this->page($actor);
        $original = $page->latestRevision->getKey();
        // Simulate a previously approved baseline; there is no publication UI in this phase.
        $page->forceFill(['published_revision_id' => $original, 'published_at' => now()->subMinute()])->save();
        $this->panel($actor);
        Livewire::test(EditCmsPage::class, ['record' => $page->getRouteKey()])
            ->fillForm($this->content('Revised title'))->call('save')->assertHasNoFormErrors();
        $page->refresh();
        $this->assertSame((int) $page->latestRevision->getKey(), (int) $page->published_revision_id);
        $this->assertSame('Revised title', $page->publishedRevision->title);
        $this->assertSame('Revised title', $page->latestRevision->title);
        $this->assertSame(2, $page->revisions()->count());
        $this->assertDatabaseHas('cms_activity_logs', ['action' => 'page.demo.direct_published', 'page_revision_id' => $page->latestRevision->getKey()]);
    }

    public function test_stale_filament_edit_is_rejected(): void
    {
        $actor = $this->account();
        $page = $this->page($actor);
        $this->panel($actor);
        $editor = Livewire::test(EditCmsPage::class, ['record' => $page->getRouteKey()]);
        app(DraftContentService::class)->revisePage($actor, $page, 1, $this->content('Concurrent edit'));
        $editor->fillForm($this->content('Stale edit'))->call('save')->assertHasFormErrors(['body']);
        $this->assertSame(2, $page->revisions()->count());
        $this->assertSame('Concurrent edit', $page->fresh()->latestRevision->title);
    }

    public function test_duplicate_slug_is_reported_on_form(): void
    {
        $actor = $this->account();
        $this->page($actor);
        $this->panel($actor);
        Livewire::test(CreateCmsPage::class)
            ->fillForm(['slug' => 'test-page'] + $this->content())
            ->call('create')->assertHasFormErrors(['slug']);
        $this->assertSame(1, CmsPage::query()->count());
    }

    public function test_policy_denies_member_and_disallows_deletion_even_for_admin(): void
    {
        $actor = $this->account();
        $page = $this->page($actor);
        $member = $this->account(false);
        $this->assertFalse(Gate::forUser($member)->allows('viewAny', CmsPage::class));
        $this->assertFalse(Gate::forUser($member)->allows('create', CmsPage::class));
        $this->assertFalse(Gate::forUser($member)->allows('update', $page));
        $this->assertTrue(Gate::forUser($actor)->allows('update', $page));
        $this->assertFalse(Gate::forUser($actor)->allows('delete', $page));
        $this->assertFalse(Gate::forUser($actor)->allows('deleteAny', CmsPage::class));
    }

    public function test_preview_displays_historical_revision_as_escaped_text_and_is_not_cacheable(): void
    {
        $actor = $this->account();
        $service = app(DraftContentService::class);
        $page = $service->createPage($actor, 'safe-preview', [
            'title' => 'Original preview', 'body' => '<script>alert(1)</script>',
        ]);
        $service->revisePage($actor, $page, 1, $this->content('New title'));
        $this->actingAs($actor, 'web');
        $response = $this->get(route('gef.cms.pages.history', ['page' => $page->getKey(), 'revision' => 1]));
        $response->assertOk()->assertSee('Original preview')->assertSee('<script>alert(1)</script>')
            ->assertDontSee('<script>alert(1)</script>', false)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_preview_does_not_resolve_revision_from_different_page(): void
    {
        $actor = $this->account();
        $first = $this->page($actor, 'first');
        $second = $this->page($actor, 'second');
        app(DraftContentService::class)->revisePage($actor, $second, 1, $this->content('Other page revision'));
        $this->actingAs($actor, 'web')->get(route('gef.cms.pages.history', ['page' => $first->getKey(), 'revision' => 2]))->assertNotFound();
    }

    public function test_preview_redirects_guest_and_denies_regular_member(): void
    {
        $actor = $this->account();
        $page = $this->page($actor);
        $url = route('gef.cms.pages.history', ['page' => $page->getKey()]);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($this->account(false), 'web')->get($url)->assertForbidden();
    }
}
