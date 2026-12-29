<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Forms\CmsMediaSelect;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use App\Modules\PublicPortal\Services\Cms\EditorialImageFormat;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaLibrary;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaTrash;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

final class CmsMediaEditorFlowFixTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $connection = DB::connection();
        if (! app()->environment('testing')
            || config('database.default') !== 'pgsql'
            || $connection->getDriverName() !== 'pgsql'
            || ! in_array($connection->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
            || $connection->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Tests require disposable local PostgreSQL gef_platform_test.');
        }
        if (! EditorialImageFormat::codecsAvailable()) {
            throw new RuntimeException('PHP GD with JPEG, PNG, and WebP support is required.');
        }
    }

    private function editor(): User
    {
        config([
            'gef_demo_auth.cms_admin_emails' => ['media-flow-admin@example.test'],
            'cache.default' => 'array', 'session.driver' => 'array',
        ]);
        return User::query()->create([
            'name' => 'Media editor flow tester',
            'email' => 'media-flow-admin@example.test',
            'password' => Hash::make('Local-test-password!'),
        ]);
    }

    private function upload(User $actor, string $name): CmsMediaAsset
    {
        return app(EditorialMediaLibrary::class)->upload($actor, [
            'image' => UploadedFile::fake()->image($name, 60, 40),
        ]);
    }

    public function test_single_file_upload_does_not_require_title_or_alt_text(): void
    {
        Storage::fake(EditorialMediaLibrary::DISK);
        $asset = $this->upload($this->editor(), 'river-restoration.png');

        $this->assertSame('river restoration', $asset->title);
        $this->assertSame('[REVIEW REQUIRED] river restoration', $asset->alt_text);
        Storage::disk(EditorialMediaLibrary::DISK)->assertExists($asset->storage_path);
        $this->assertDatabaseCount('cms_media_assets', 1);
    }

    public function test_media_selector_preloads_safe_image_thumbnails_and_ignores_trash(): void
    {
        Storage::fake(EditorialMediaLibrary::DISK);
        $actor = $this->editor();
        $visible = app(EditorialMediaLibrary::class)->upload($actor, [
            'title' => '<script>alert(1)</script>',
            'alt_text' => 'A conservation image',
            'image' => UploadedFile::fake()->image('forest.png', 60, 40),
        ]);
        $trashed = $this->upload($actor, 'archived.png');
        app(EditorialMediaTrash::class)->trash($actor, $trashed);

        $field = CmsMediaSelect::make('media_asset_id');
        $this->assertTrue($field->isPreloaded());
        $this->assertTrue($field->isHtmlAllowed());
        $this->assertNotNull($field->getCreateOptionUsing());
        $this->assertTrue($field->hasCreateOptionActionFormSchema());

        $options = CmsMediaSelect::libraryOptions();
        $this->assertArrayHasKey((string) $visible->getKey(), $options);
        $this->assertArrayNotHasKey((string) $trashed->getKey(), $options);
        $this->assertStringContainsString('src=', $options[(string) $visible->getKey()]);
        $this->assertStringContainsString('&lt;script&gt;', $options[(string) $visible->getKey()]);
        $this->assertStringNotContainsString('<script>', $options[(string) $visible->getKey()]);
    }

    public function test_unauthorized_bulk_trash_is_denied(): void
    {
        Storage::fake(EditorialMediaLibrary::DISK);
        $admin = $this->editor();
        $asset = $this->upload($admin, 'protected.png');
        $member = User::query()->create([
            'name' => 'Regular member', 'email' => 'media-flow-member@example.test',
            'password' => Hash::make('Local-test-password!'),
        ]);

        try {
            app(EditorialMediaTrash::class)->trashBatch($member, [$asset]);
            $this->fail('Unauthorized member was allowed to trash media.');
        } catch (AuthorizationException $expected) {
            $this->assertTrue(CmsMediaAsset::query()->inLibrary()->whereKey($asset->getKey())->exists());
            $this->assertDatabaseCount('cms_media_lifecycle_events', 0);
        }
    }

    public function test_bulk_trash_moves_unused_images_but_protects_saved_page_references(): void
    {
        Storage::fake(EditorialMediaLibrary::DISK);
        $actor = $this->editor();
        $used = $this->upload($actor, 'in-use.png');
        $unused1 = $this->upload($actor, 'free-one.png');
        $unused2 = $this->upload($actor, 'free-two.png');

        app(DraftContentService::class)->createPage($actor, 'about', [
            'title' => 'About', 'body' => 'Existing portal content',
            'content_blocks' => [[
                'type' => 'hero',
                'data' => [
                    'heading' => 'Forest conservation', 'body' => 'A message about forests',
                    'image_key' => 'forest', 'media_asset_id' => (string) $used->getKey(),
                    'image_alt' => 'Forest', 'cta_label' => 'Projects',
                    'cta_target' => 'projects', 'visible' => true,
                ],
            ]],
        ]);

        $result = app(EditorialMediaTrash::class)->trashBatch($actor, [$unused1, $used, $unused2]);
        $this->assertSame(['moved' => 2, 'skipped' => 1], $result);
        $this->assertTrue(CmsMediaAsset::query()->inLibrary()->whereKey($used->getKey())->exists());
        $this->assertTrue(CmsMediaAsset::query()->inTrash()->whereKey($unused1->getKey())->exists());
        $this->assertTrue(CmsMediaAsset::query()->inTrash()->whereKey($unused2->getKey())->exists());
        $this->assertDatabaseCount('cms_media_lifecycle_events', 2);
        Storage::disk(EditorialMediaLibrary::DISK)->assertExists($unused1->storage_path);
    }
}
