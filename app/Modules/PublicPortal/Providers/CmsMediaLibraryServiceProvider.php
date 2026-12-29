<?php
namespace App\Modules\PublicPortal\Providers;

use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use App\Modules\PublicPortal\Policies\CmsMediaAssetPolicy;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaLibrary;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class CmsMediaLibraryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Dedicated private disk, independent of the application's public disk.
        config(['filesystems.disks.'.EditorialMediaLibrary::DISK=>[
            'driver'=>'local', 'root'=>\App\Modules\PublicPortal\Services\Cms\CmsAccess::configuredMediaRoot() ?? storage_path('app/private/gef-f06-media'),
            'visibility'=>'private', 'serve'=>false, 'throw'=>true,
        ]]);
    }

    public function boot(): void
    {
        Gate::policy(CmsMediaAsset::class, CmsMediaAssetPolicy::class);
        if (!\App\Modules\PublicPortal\Services\Cms\CmsAccess::enabled()) return;
        $this->loadRoutesFrom(dirname(__DIR__).'/routes/cms-media.php');
    }
}
