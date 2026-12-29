<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaLibrary;
use App\Modules\PublicPortal\Services\Cms\LocalPublicationService;
use App\Modules\PublicPortal\Services\Cms\PortalPageTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Regression: About/Community portal_intro images must be public only after publishing. */
final class CmsPortalIntroPublicMediaTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = DB::connection();
        if (! app()->environment('testing') || $db->getDriverName() !== 'pgsql'
            || ! in_array($db->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
            || $db->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Media route regression tests require isolated local PostgreSQL gef_platform_test.');
        }
    }

    private function admin(): User
    {
        config([
            'gef_demo_auth.cms_admin_emails' => ['about-photo-admin@example.test'],
            'gef_cms.require_page_review_approval' => false,
            'gef_cms.require_editorial_approval' => false,
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);

        return User::query()->create([
            'name' => 'About photo test admin',
            'email' => 'about-photo-admin@example.test',
            'password' => Hash::make('Local-media-test-password!'),
        ]);
    }

    private function media(User $actor): CmsMediaAsset
    {
        Storage::fake(EditorialMediaLibrary::DISK);

        $asset = new CmsMediaAsset();
        $asset->forceFill([
            'title' => 'Illustrative photograph',
            'alt_text' => '[REVIEW REQUIRED] sample photograph',
            'storage_path' => str_repeat('b', 32).'.png',
            'mime_type' => 'image/png',
            'size_bytes' => 8,
            'width' => 2,
            'height' => 2,
            'sha256' => str_repeat('b', 64),
            'uploaded_by' => $actor->getKey(),
            'created_at' => now(),
        ])->saveOrFail();

        Storage::disk(EditorialMediaLibrary::DISK)->put($asset->storage_path, 'testbytes');

        return $asset;
    }

    private function intro(CmsMediaAsset $asset, bool $visible = true): array
    {
        return [[
            'type' => 'portal_intro',
            'data' => [
                'eyebrow' => 'ABOUT GEF IN KENYA',
                'heading' => 'Connecting people and projects',
                'body' => 'Environmental action in Kenya.',
                'image_key' => 'photo-sustainability',
                'media_asset_id' => $asset->getKey(),
                'visible' => $visible,
            ],
        ]];
    }

    private function createAbout(User $admin, array $blocks): \App\Modules\PublicPortal\Models\Cms\CmsPage
    {
        return app(DraftContentService::class)->createPage($admin, 'about', [
            'title' => 'About GEF',
            'summary' => 'About GEF Kenya',
            'body' => 'About page content.',
            'template_key' => PortalPageTemplates::keyFor('about'),
            'content_blocks' => $blocks,
        ]);
    }

    private function publish(User $admin, \App\Modules\PublicPortal\Models\Cms\CmsPage $page): void
    {
        $fresh = $page->fresh();
        app(LocalPublicationService::class)->release(
            $admin,
            'page',
            (int) $fresh->getKey(),
            (int) $fresh->latestRevision->getKey(),
            (int) ($fresh->published_revision_id ?? 0),
        );
    }

    public function test_about_intro_photo_is_private_until_the_page_revision_is_published(): void
    {
        $admin = $this->admin();
        $asset = $this->media($admin);
        $page = $this->createAbout($admin, $this->intro($asset));
        $url = route('gef.portal.media.show', ['asset' => $asset->getKey()]);

        $this->get($url)->assertNotFound();

        $this->publish($admin, $page);

        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('gef.portal.about'))->assertOk()->assertSee($url);
    }

    public function test_private_newer_draft_cannot_make_its_about_photo_public(): void
    {
        $admin = $this->admin();
        $asset = $this->media($admin);
        $page = $this->createAbout($admin, []);
        $this->publish($admin, $page);

        app(DraftContentService::class)->revisePage($admin, $page, 1, [
            'title' => 'About GEF with a draft image',
            'summary' => 'About GEF Kenya',
            'body' => 'This newer revision is private.',
            'template_key' => PortalPageTemplates::keyFor('about'),
            'content_blocks' => $this->intro($asset),
        ]);

        $this->get(route('gef.portal.media.show', ['asset' => $asset->getKey()]))->assertNotFound();
    }

    public function test_hidden_published_intro_does_not_expose_its_image(): void
    {
        $admin = $this->admin();
        $asset = $this->media($admin);
        $page = $this->createAbout($admin, $this->intro($asset, false));
        $this->publish($admin, $page);

        $this->get(route('gef.portal.media.show', ['asset' => $asset->getKey()]))->assertNotFound();
    }
}
