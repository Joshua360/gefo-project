<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsPages\Pages\EditCmsPage;
use App\Modules\PublicPortal\Models\Cms\CmsActivityLog;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use App\Modules\PublicPortal\Services\Cms\CmsPageEditorialReview;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaLibrary;
use Illuminate\Support\Facades\Storage;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use App\Modules\PublicPortal\Services\Cms\LocalPublicationService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Acceptance coverage for an authorized publisher's one-click page Save. */
final class CmsPublisherOneClickSaveTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = DB::connection();
        if (!app()->environment('testing') || $db->getDriverName() !== 'pgsql'
            || !in_array($db->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
            || $db->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('One-click publishing tests require isolated local PostgreSQL gef_platform_test.');
        }
    }

    private function admin(): User
    {
        config([
            'gef_demo_auth.cms_admin_emails' => ['oneclick-admin@example.test'],
            'gef_cms.require_editorial_approval' => false,
            'gef_cms.require_page_review_approval' => false,
        ]);
        return User::query()->create([
            'name' => 'One-click CMS administrator',
            'email' => 'oneclick-admin@example.test',
            'password' => Hash::make('Local-only-one-click-test-password!'),
        ]);
    }

    private function content(string $title, string $body): array
    {
        return ['title' => $title, 'summary' => 'About editorial updates', 'body' => $body, 'body_format' => 'html'];
    }

    public function test_filament_save_makes_updated_about_content_public_even_when_review_is_required(): void
    {
        $admin = $this->admin();
        $page = app(DraftContentService::class)->createPage($admin, 'about', $this->content('Old About', '<p>Original about content.</p>'));
        $first = $page->latestRevision;
        app(LocalPublicationService::class)->release($admin, 'page', $page->id, $first->id, 0);
        config(['gef_cms.require_editorial_approval' => true, 'gef_cms.require_page_review_approval' => true]);

        $this->actingAs($admin, 'web');
        Filament::setCurrentPanel('admin');
        Livewire::test(EditCmsPage::class, ['record' => $page->getRouteKey()])
            ->fillForm(['title' => 'Updated About GEF', 'body' => '<p>New public About content after Save.</p>'])
            ->call('save')
            ->assertHasNoFormErrors();

        $page->refresh();
        $this->assertSame(2, $page->latestRevision->revision_number);
        $this->assertSame((int) $page->latestRevision->getKey(), (int) $page->published_revision_id);
        $this->assertSame('Updated About GEF', $page->publishedRevision->title);
        $this->assertDatabaseHas('cms_activity_logs', [
            'action' => 'page.demo.direct_published',
            'page_revision_id' => $page->published_revision_id,
            'actor_id' => $admin->getKey(),
        ]);
        $this->get(route('gef.portal.about'))->assertOk()->assertSee('Updated About GEF');

        $this->assertSame(0, Artisan::call('gef:cms:acceptance', ['--details' => true]));
        $this->assertStringNotContainsString('Published revision lacks the required approval', Artisan::output());
        $this->assertStringContainsString('saved and published directly by an authorized CMS publisher', Artisan::output());
    }

    public function test_publisher_save_goes_live_even_with_provisional_image_description(): void
    {
        $admin = $this->admin();
        Storage::fake(EditorialMediaLibrary::DISK);
        $asset = new CmsMediaAsset();
        $asset->forceFill([
            'title' => 'hands2', 'alt_text' => '[REVIEW REQUIRED] hands2',
            'storage_path' => 'hands2.png', 'mime_type' => 'image/png',
            'size_bytes' => 8, 'width' => 80, 'height' => 60,
            'sha256' => str_repeat('a', 64), 'uploaded_by' => $admin->getKey(),
            'created_at' => now(),
        ])->saveOrFail();
        Storage::disk(EditorialMediaLibrary::DISK)->put($asset->storage_path, 'testbytes');

        $page = app(DraftContentService::class)->createPage(
            $admin, 'about', $this->content('Old About', '<p>Earlier public content.</p>'),
        );
        $first = $page->latestRevision;
        app(LocalPublicationService::class)->release($admin, 'page', $page->id, $first->id, 0);
        config(['gef_cms.require_editorial_approval' => true, 'gef_cms.require_page_review_approval' => true]);
        $updated = $this->content('About with new photo', '<p>The new About page is public.</p>');
        $updated['content_blocks'] = [[
            'type' => 'portal_intro',
            'data' => [
                'eyebrow' => 'ABOUT', 'heading' => 'A better About page',
                'body' => 'The image has unfinished metadata.',
                'image_key' => 'photo-sustainability',
                'media_asset_id' => $asset->getKey(),
                'visible' => true,
                // image_alt intentionally omitted: it can be added later.
            ],
        ]];
        $saved = app(LocalPublicationService::class)->savePageAndPublish(
            $admin, $page, 1, $first->getKey(), $updated,
        );
        $this->assertSame($saved->getKey(), $page->fresh()->published_revision_id);
        $review = app(CmsPageEditorialReview::class)->inspect($page->fresh(), $saved);
        $this->assertTrue($review['ready'], implode(' ', $review['blockers']));
        $this->assertNotEmpty($review['warnings']);
        $this->get(route('gef.portal.about'))->assertOk()
            ->assertSee('A better About page')->assertDontSee('[REVIEW REQUIRED]');
    }

    public function test_missing_original_file_remains_a_publication_blocker(): void
    {
        $admin = $this->admin();
        Storage::fake(EditorialMediaLibrary::DISK);
        $asset = new CmsMediaAsset();
        $asset->forceFill([
            'title' => 'missing-photo', 'alt_text' => '[REVIEW REQUIRED] missing photo',
            'storage_path' => 'missing-photo.png', 'mime_type' => 'image/png',
            'size_bytes' => 8, 'width' => 80, 'height' => 60,
            'sha256' => str_repeat('b', 64), 'uploaded_by' => $admin->getKey(),
            'created_at' => now(),
        ])->saveOrFail();
        // Deliberately do NOT write this image to the private media disk.
        $page = app(DraftContentService::class)->createPage(
            $admin, 'missing-photo-protection', $this->content('Initial page', '<p>Initial content.</p>'),
        );
        $next = $this->content('Updated page', '<p>Image file is absent.</p>');
        $next['content_blocks'] = [[
            'type' => 'image',
            'data' => [
                'heading' => 'A missing photo', 'image_key' => 'photo-sustainability',
                'media_asset_id' => $asset->getKey(), 'visible' => true,
            ],
        ]];
        try {
            app(LocalPublicationService::class)->savePageAndPublish($admin, $page, 1, 0, $next);
            $this->fail('An image with missing original data must not publish.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('release', $error->errors());
            $this->assertStringContainsString('original file is missing', $error->errors()['release'][0]);
        }
        $this->assertSame(1, $page->fresh()->revisions()->count());
        $this->assertNull($page->fresh()->published_revision_id);
    }

    public function test_publisher_can_choose_save_as_draft_without_changing_public_page(): void
    {
        $admin = $this->admin();
        $page = app(DraftContentService::class)->createPage(
            $admin, 'oneclick-optional-draft', $this->content('Published title', '<p>Published version.</p>'),
        );
        $published = $page->latestRevision;
        app(LocalPublicationService::class)->release($admin, 'page', $page->id, $published->id, 0);
        config(['gef_cms.require_editorial_approval' => true]);

        $this->actingAs($admin, 'web');
        Filament::setCurrentPanel('admin');
        Livewire::test(EditCmsPage::class, ['record' => $page->getRouteKey()])
            ->fillForm(['title' => 'Private work in progress'])
            ->call('saveAsDraft')->assertHasNoFormErrors();

        $page->refresh();
        $this->assertSame(2, $page->latestRevision->revision_number);
        $this->assertSame('Private work in progress', $page->latestRevision->title);
        $this->assertSame((int) $published->id, (int) $page->published_revision_id);
        $this->assertDatabaseMissing('cms_activity_logs', [
            'action' => 'page.demo.direct_published',
            'page_revision_id' => $page->latestRevision->getKey(),
        ]);
    }

    public function test_unpublishable_changes_roll_back_both_the_draft_and_public_pointer(): void
    {
        $admin = $this->admin();
        $page = app(DraftContentService::class)->createPage($admin, 'oneclick-rollback', $this->content('Original', '<p>Original visible content.</p>'));
        $original = $page->latestRevision;
        app(LocalPublicationService::class)->release($admin, 'page', $page->id, $original->id, 0);
        $beforeLogs = CmsActivityLog::query()->count();

        try {
            app(LocalPublicationService::class)->savePageAndPublish(
                $admin, $page, 1, $original->id,
                $this->content('Now empty', ''),
            );
            $this->fail('Saving empty public content should fail publication.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('release', $exception->errors());
        }

        $page->refresh();
        $this->assertSame(1, $page->revisions()->count());
        $this->assertSame((int) $original->id, (int) $page->published_revision_id);
        $this->assertSame($beforeLogs, CmsActivityLog::query()->count());
    }

    public function test_outdated_publication_pointer_is_rejected_without_a_new_revision(): void
    {
        $admin = $this->admin();
        $page = app(DraftContentService::class)->createPage($admin, 'oneclick-stale', $this->content('Original', '<p>Original text.</p>'));
        $first = $page->latestRevision;
        app(LocalPublicationService::class)->release($admin, 'page', $page->id, $first->id, 0);

        try {
            app(LocalPublicationService::class)->savePageAndPublish(
                $admin, $page, 1, 0,
                $this->content('Stale publication', '<p>This must not publish.</p>'),
            );
            $this->fail('An outdated published pointer must not be overwritten.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('release', $exception->errors());
        }
        $this->assertSame(1, $page->revisions()->count());
        $this->assertSame((int) $first->id, (int) $page->fresh()->published_revision_id);
    }

    public function test_account_without_cms_publisher_permissions_cannot_direct_publish(): void
    {
        $this->admin();
        $member = User::query()->create([
            'name' => 'Regular account', 'email' => 'regular-oneclick@example.test',
            'password' => Hash::make('Local-only-member-password!'),
        ]);
        $admin = User::query()->where('email', 'oneclick-admin@example.test')->firstOrFail();
        $page = app(DraftContentService::class)->createPage($admin, 'oneclick-private', $this->content('Private', '<p>Not public.</p>'));

        $this->expectException(AuthorizationException::class);
        app(LocalPublicationService::class)->savePageAndPublish(
            $member, $page, 1, 0, $this->content('Unauthorized', '<p>Must not publish.</p>'),
        );
    }
}
