<?php
namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use App\Modules\PublicPortal\Services\Cms\EditorialImageFormat;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaLibrary;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class CmsMediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $c = DB::connection();
        if (!app()->environment('testing') || config('database.default') !== 'pgsql' || $c->getDriverName() !== 'pgsql'
            || !in_array($c->getConfig('host'), ['127.0.0.1','localhost','::1'], true)
            || $c->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Tests require local PostgreSQL gef_platform_test. No database reset performed.');
        }
        if (!EditorialImageFormat::codecsAvailable()) throw new RuntimeException('PHP GD with JPEG, PNG and WebP support is required for these tests.');
    }

    private function account(bool $admin = true): User
    {
        config(['gef_demo_auth.cms_admin_emails'=>['media-admin@example.test'],'cache.default'=>'array','session.driver'=>'array']);
        return User::query()->create(['name'=>'Media test account','email'=>$admin?'media-admin@example.test':'media-member@example.test','password'=>Hash::make('Local-test-password!')]);
    }

    private function data(mixed $file): array
    {
        return ['title'=>'Restoration photograph','alt_text'=>'A landscape restoration site','credit'=>'Example photographer','image'=>$file];
    }

    private function uploaded(User $admin): CmsMediaAsset
    {
        Storage::fake(EditorialMediaLibrary::DISK);
        return app(EditorialMediaLibrary::class)->upload($admin,$this->data(UploadedFile::fake()->image('landscape.png',320,180)));
    }

    public function test_valid_image_is_processed_and_stored_on_private_disk(): void
    {
        $actor = $this->account(); $asset = $this->uploaded($actor);
        $disk = Storage::disk(EditorialMediaLibrary::DISK);
        $disk->assertExists($asset->storage_path);
        $contents = $disk->get($asset->storage_path);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}\.png$/',$asset->storage_path);
        $this->assertSame('image/png',$asset->mime_type);
        $this->assertSame(320,$asset->width);
        $this->assertSame(180,$asset->height);
        $this->assertSame(strlen($contents),$asset->size_bytes);
        $this->assertSame(hash('sha256',$contents),$asset->sha256);
        $this->assertEquals($actor->getKey(),$asset->uploaded_by);
        $this->assertSame('Example photographer',$asset->credit);
        $this->assertFalse(config('filesystems.disks.'.EditorialMediaLibrary::DISK.'.serve'));
    }

    public function test_non_image_payload_is_rejected_even_with_image_filename(): void
    {
        $actor = $this->account(); Storage::fake(EditorialMediaLibrary::DISK);
        $file = UploadedFile::fake()->createWithContent('fake.jpg','<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        try { app(EditorialMediaLibrary::class)->upload($actor,$this->data($file)); $this->fail('Invalid file accepted.'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('image',$error->errors()); }
        $this->assertDatabaseCount('cms_media_assets',0);
        $this->assertSame([],Storage::disk(EditorialMediaLibrary::DISK)->allFiles());
    }

    public function test_client_supplied_storage_path_is_not_an_upload(): void
    {
        $actor = $this->account(); Storage::fake(EditorialMediaLibrary::DISK);
        try { app(EditorialMediaLibrary::class)->upload($actor,$this->data('../existing.png')); $this->fail('Path accepted.'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('image',$error->errors()); }
        $this->assertDatabaseCount('cms_media_assets',0);
    }

    public function test_member_cannot_create_media(): void
    {
        $member = $this->account(false);
        $this->expectException(AuthorizationException::class);
        app(EditorialMediaLibrary::class)->upload($member,$this->data(UploadedFile::fake()->image('landscape.jpg',32,24)));
    }

    public function test_image_preview_requires_authorised_administrator(): void
    {
        $admin = $this->account(); $member = $this->account(false); $asset = $this->uploaded($admin);
        $url = route('gef.cms.media.preview',['asset'=>$asset->getKey()]);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($member,'web')->get($url)->assertForbidden();
        $response = $this->actingAs($admin,'web')->get($url);
        $response->assertOk()->assertHeader('Content-Type','image/png')->assertHeader('X-Content-Type-Options','nosniff');
        $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $this->assertSame(Storage::disk(EditorialMediaLibrary::DISK)->get($asset->storage_path),$response->streamedContent());
    }

    public function test_missing_file_returns_not_found(): void
    {
        $admin = $this->account(); $asset = $this->uploaded($admin);
        Storage::disk(EditorialMediaLibrary::DISK)->delete($asset->storage_path);
        $this->actingAs($admin,'web')->get(route('gef.cms.media.preview',['asset'=>$asset->getKey()]))->assertNotFound();
    }

    public function test_asset_binary_is_immutable_but_description_can_be_versioned(): void
    {
        $admin = $this->account(); $asset = $this->uploaded($admin);
        $gate = Gate::forUser($admin);
        $this->assertTrue($gate->allows('view',$asset));
        $this->assertTrue($gate->allows('update',$asset));
        $this->assertTrue($gate->allows('delete', $asset));
        $this->assertTrue($gate->allows('restore', $asset));
        foreach (['deleteAny','replicate','forceDelete'] as $ability) $this->assertTrue($gate->denies($ability,$asset));
    }
}
