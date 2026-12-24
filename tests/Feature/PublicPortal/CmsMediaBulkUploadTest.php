<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Services\Cms\BulkEditorialMediaUploader;
use App\Modules\PublicPortal\Services\Cms\EditorialImageFormat;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaLibrary;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class CmsMediaBulkUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $connection = DB::connection();
        if (! app()->environment('testing') || config('database.default') !== 'pgsql'
            || $connection->getDriverName() !== 'pgsql'
            || ! in_array($connection->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
            || $connection->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Tests require disposable local PostgreSQL gef_platform_test.');
        }
        if (! EditorialImageFormat::codecsAvailable()) {
            throw new RuntimeException('PHP GD with JPEG, PNG and WebP support is required.');
        }
    }

    private function user(bool $admin = true): User
    {
        config(['gef_demo_auth.cms_admin_emails' => ['upload-admin@example.test'], 'cache.default' => 'array', 'session.driver' => 'array']);
        return User::factory()->withTwoFactor()->create([
            'name' => 'Upload test account',
            'email' => $admin ? 'upload-admin@example.test' : 'upload-member@example.test',
            'password' => Hash::make('Local-test-password!'),
        ]);
    }

    public function test_two_images_create_two_separate_private_media_records(): void
    {
        Storage::fake(EditorialMediaLibrary::DISK);
        $result = app(BulkEditorialMediaUploader::class)->upload($this->user(), [
            'images' => [
                UploadedFile::fake()->image('forest-restoration.png', 40, 32),
                UploadedFile::fake()->image('watershed-conservation.png', 40, 32),
            ],
            'credit' => 'Demo photographer',
        ]);
        $this->assertSame(['total' => 2, 'uploaded' => 2, 'failed' => 0], $result);
        $this->assertDatabaseCount('cms_media_assets', 2);
        $assets = DB::table('cms_media_assets')->orderBy('id')->get();
        $this->assertSame('forest restoration', $assets[0]->title);
        $this->assertSame('[REVIEW REQUIRED] forest restoration', $assets[0]->alt_text);
        $this->assertSame('Demo photographer', $assets[1]->credit);
        $this->assertNotSame($assets[0]->storage_path, $assets[1]->storage_path);
        Storage::disk(EditorialMediaLibrary::DISK)->assertExists($assets[0]->storage_path);
        Storage::disk(EditorialMediaLibrary::DISK)->assertExists($assets[1]->storage_path);
    }

    public function test_bad_image_does_not_prevent_other_files_from_importing(): void
    {
        Storage::fake(EditorialMediaLibrary::DISK);
        $result = app(BulkEditorialMediaUploader::class)->upload($this->user(), [
            'images' => [
                UploadedFile::fake()->image('valid.png', 40, 32),
                UploadedFile::fake()->createWithContent('bad.jpg', '<svg>not a photo</svg>'),
            ],
        ]);
        $this->assertSame(['total' => 2, 'uploaded' => 1, 'failed' => 1], $result);
        $this->assertDatabaseCount('cms_media_assets', 1);
        $this->assertCount(1, Storage::disk(EditorialMediaLibrary::DISK)->allFiles());
    }

    public function test_rejects_a_client_supplied_storage_path(): void
    {
        Storage::fake(EditorialMediaLibrary::DISK);
        $result = app(BulkEditorialMediaUploader::class)->upload($this->user(), ['images' => ['private/other.png']]);
        $this->assertSame(['total' => 1, 'uploaded' => 0, 'failed' => 1], $result);
        $this->assertDatabaseCount('cms_media_assets', 0);
    }

    public function test_member_is_denied_even_with_valid_images(): void
    {
        $this->expectException(AuthorizationException::class);
        app(BulkEditorialMediaUploader::class)->upload($this->user(false), [
            'images' => [UploadedFile::fake()->image('private.png', 40, 32)],
        ]);
    }

    public function test_more_than_twenty_files_are_rejected_before_any_write(): void
    {
        Storage::fake(EditorialMediaLibrary::DISK);
        try {
            app(BulkEditorialMediaUploader::class)->upload($this->user(), [
                'images' => array_fill(0, 21, 'not-a-file'),
            ]);
            $this->fail('Expected validation rejection.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('images', $exception->errors());
        }
        $this->assertDatabaseCount('cms_media_assets', 0);
    }

    public function test_filenames_become_provisional_not_published_descriptions(): void
    {
        $this->assertSame('Restored forest 2026', BulkEditorialMediaUploader::provisionalTitle('Restored_forest-2026.jpg'));
        $this->assertSame('Uploaded image', BulkEditorialMediaUploader::provisionalTitle('...webp'));
    }
}
