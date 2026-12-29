<?php
namespace App\Modules\PublicPortal\Providers;

use Illuminate\Support\ServiceProvider;

final class CmsPublishedMediaServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (!\App\Modules\PublicPortal\Services\Cms\CmsAccess::publicMediaEnabled()) {
            return;
        }
        $this->loadRoutesFrom(dirname(__DIR__).'/routes/cms-public-media.php');
    }
}
