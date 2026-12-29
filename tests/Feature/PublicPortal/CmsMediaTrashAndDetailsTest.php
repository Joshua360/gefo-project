<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsMediaAssets\CmsMediaAssetResource;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use App\Modules\PublicPortal\Services\Cms\AvailableMediaAsset;
use App\Modules\PublicPortal\Services\Cms\CmsBlockContent;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaLibrary;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaTrash;
use App\Modules\PublicPortal\Services\Cms\BannerDraftService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class CmsMediaTrashAndDetailsTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $connection = DB::connection();
        if (! app()->environment('testing') || config('database.default') !== 'pgsql'
            || $connection->getDriverName() !== 'pgsql'
            || ! in_array($connection->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
            || $connection->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('This test may only reset local PostgreSQL gef_platform_test.');
        }
    }

    private function account(bool $admin = true): User
    {
        config([
            'gef_demo_auth.cms_admin_emails' => ['media-trash-admin@example.test'],
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);
        return User::query()->create([
            'name' => 'Media audit tester',
            'email' => $admin ? 'media-trash-admin@example.test' : 'media-member@example.test',
            'password' => Hash::make('Local-test-password!'),
        ]);
    }

    private function asset(User $actor): CmsMediaAsset
    {
        Storage::fake(EditorialMediaLibrary::DISK);
        $asset = new CmsMediaAsset;
        $asset->forceFill([
            'title' => 'Watershed photograph',
            'alt_text' => 'Aerial photograph of a watershed',
            'credit' => 'GEF demo editor',
            'storage_path' => str_repeat('b', 32).'.png',
            'mime_type' => 'image/png',
            'size_bytes' => 5, 'width' => 2, 'height' => 2,
            'sha256' => str_repeat('a', 64),
            'uploaded_by' => $actor->getKey(),
            'created_at' => now(),
        ])->saveOrFail();
        Storage::disk(EditorialMediaLibrary::DISK)->put($asset->storage_path, 'image');
        return $asset;
    }

    public function test_unused_image_can_be_moved_to_trash_and_restored_without_losing_audit_history(): void
    {
        $admin = $this->account();
        $asset = $this->asset($admin);
        $service = app(EditorialMediaTrash::class);
        $this->assertTrue(Gate::forUser($admin)->allows('delete', $asset));
        $this->assertTrue(CmsMediaAsset::query()->inLibrary()->whereKey($asset->id)->exists());

        $service->trash($admin, $asset);
        $this->assertFalse(CmsMediaAsset::query()->inLibrary()->whereKey($asset->id)->exists());
        $this->assertTrue(CmsMediaAsset::query()->inTrash()->whereKey($asset->id)->exists());
        $this->assertDatabaseHas('cms_media_lifecycle_events', ['media_asset_id' => $asset->id, 'action' => 'trashed']);
        Storage::disk(EditorialMediaLibrary::DISK)->assertExists($asset->storage_path);

        // A second click cannot create another deletion event.
        $service->trash($admin, $asset);
        $this->assertDatabaseCount('cms_media_lifecycle_events', 1);

        $service->restore($admin, $asset);
        $this->assertTrue(CmsMediaAsset::query()->inLibrary()->whereKey($asset->id)->exists());
        $this->assertDatabaseCount('cms_media_lifecycle_events', 2);
        $this->assertDatabaseHas('cms_media_lifecycle_events', ['media_asset_id' => $asset->id, 'action' => 'restored']);
    }

    public function test_archived_image_cannot_be_selected_in_new_content(): void
    {
        $admin = $this->account(); $asset = $this->asset($admin);
        app(EditorialMediaTrash::class)->trash($admin, $asset);
        $this->assertFalse(Validator::make(['media_asset_id' => $asset->id], [
            'media_asset_id' => ['required', new AvailableMediaAsset()],
        ])->passes());
        $this->expectException(ValidationException::class);
        CmsBlockContent::validate([[
            'type' => 'hero',
            'data' => [
                'heading' => 'Restoration', 'body' => 'Intro', 'image_key' => 'forest',
                'media_asset_id' => $asset->id, 'image_alt' => 'Forest',
                'cta_label' => 'Projects', 'cta_target' => 'projects', 'visible' => true,
            ],
        ]]);
    }

    public function test_image_used_by_an_unpublished_page_revision_cannot_be_trashed(): void
    {
        $admin = $this->account(); $asset = $this->asset($admin);
        app(DraftContentService::class)->createPage($admin, 'about', [
            'title' => 'About', 'body' => 'About page', 'content_blocks' => [[
                'type' => 'hero',
                'data' => [
                    'heading' => 'Restoration', 'body' => 'Intro', 'image_key' => 'forest',
                    'media_asset_id' => (string) $asset->id,
                    'image_alt' => 'Forest', 'cta_label' => 'Projects',
                    'cta_target' => 'projects', 'visible' => true,
                ],
            ]],
        ]);
        $this->expectException(ValidationException::class);
        app(EditorialMediaTrash::class)->trash($admin, $asset);
    }

    public function test_image_used_by_article_or_banner_history_cannot_be_trashed(): void
    {
        $admin = $this->account(); $asset = $this->asset($admin);
        app(DraftContentService::class)->createArticle($admin, 'a-new-story', [
            'title' => 'Story', 'body' => 'Story body', 'media_asset_id' => $asset->id,
        ]);
        try {
            app(EditorialMediaTrash::class)->trash($admin, $asset);
            $this->fail('The article reference was ignored.');
        } catch (ValidationException $expected) {
            $this->assertTrue(CmsMediaAsset::query()->inLibrary()->whereKey($asset->id)->exists());
        }
        app(BannerDraftService::class)->create($admin, 'media-banner', [
            'title' => 'Banner', 'summary' => 'Banner summary', 'image_key' => 'forest',
            'media_asset_id' => $asset->id, 'image_alt' => 'Banner photo',
            'sort_order' => 10, 'enabled' => true,
        ]);
        $this->expectException(ValidationException::class);
        app(EditorialMediaTrash::class)->trash($admin, $asset);
    }

    public function test_regular_member_cannot_trash_an_image(): void
    {
        $admin = $this->account(); $asset = $this->asset($admin);
        $member = $this->account(false);
        $this->expectException(AuthorizationException::class);
        app(EditorialMediaTrash::class)->trash($member, $asset);
    }

    public function test_grid_and_list_hide_technical_fields_while_details_view_is_available(): void
    {
        $gridColumns = CmsMediaAssetResource::gridColumns();
        $this->assertCount(1, $gridColumns);
        $this->assertCount(3, CmsMediaAssetResource::listColumns());
        $this->assertTrue(view()->exists('gef-cms::media-details'));
    }
}
