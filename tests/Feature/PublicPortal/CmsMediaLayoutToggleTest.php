<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsMediaAssets\CmsMediaAssetResource;
use App\Modules\PublicPortal\Filament\Resources\CmsMediaAssets\Pages\ListCmsMediaAssets;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

final class CmsMediaLayoutToggleTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $connection = DB::connection();

        if (! app()->environment('testing')
            || config('database.default') !== 'pgsql'
            || $connection->getDriverName() !== 'pgsql'
            || ! in_array($connection->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
            || $connection->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Media layout tests require disposable local PostgreSQL gef_platform_test.');
        }
    }

    private function signIn(): void
    {
        config([
            'gef_demo_auth.cms_admin_emails' => ['media-layout-admin@example.test'],
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);

        $admin = User::query()->create([
            'name' => 'Media layout tester',
            'email' => 'media-layout-admin@example.test',
            'password' => Hash::make('Local-test-password!'),
        ]);

        $this->actingAs($admin, 'web');
        Filament::setCurrentPanel('admin');
    }

    public function test_media_library_opens_as_responsive_image_grid(): void
    {
        $this->signIn();

        $editor = Livewire::test(ListCmsMediaAssets::class)->assertSet('mediaView', 'grid');
        $table = $editor->instance()->getTable();

        $this->assertTrue($table->hasColumnsLayout());
        $this->assertSame(CmsMediaAssetResource::GRID_BREAKPOINTS, $table->getContentGrid());
        $this->assertArrayHasKey('mime_type', $table->getFilters());
        $this->assertArrayHasKey('needs_review', $table->getFilters());
        $this->assertNotNull($table->getAction('preview'));
        $this->assertNotNull($table->getAction('metadataHistory'));
        $this->assertNotNull($table->getAction('reviewMetadata'));
    }

    public function test_layout_switches_without_erasing_existing_search(): void
    {
        $this->signIn();

        $editor = Livewire::test(ListCmsMediaAssets::class);
        $editor->set('tableSearch', 'restoration')
            ->call('setMediaView', 'list')
            ->assertSet('mediaView', 'list')
            ->assertSet('tableSearch', 'restoration');

        $this->assertFalse($editor->instance()->getTable()->hasColumnsLayout());
        $this->assertNull($editor->instance()->getTable()->getContentGrid());
        $this->assertArrayHasKey('alt_text', $editor->instance()->getTable()->getColumns());
        $this->assertArrayHasKey('uploader.email', $editor->instance()->getTable()->getColumns());

        $editor->call('setMediaView', 'grid')
            ->assertSet('mediaView', 'grid')
            ->assertSet('tableSearch', 'restoration');
        $this->assertTrue($editor->instance()->getTable()->hasColumnsLayout());
        $this->assertSame(CmsMediaAssetResource::GRID_BREAKPOINTS, $editor->instance()->getTable()->getContentGrid());
    }

    public function test_unknown_layout_is_ignored(): void
    {
        $this->signIn();

        Livewire::test(ListCmsMediaAssets::class)
            ->call('setMediaView', 'untrusted-view')
            ->assertSet('mediaView', 'grid');
    }
}
