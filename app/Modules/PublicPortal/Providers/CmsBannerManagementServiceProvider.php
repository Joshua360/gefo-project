<?php
namespace App\Modules\PublicPortal\Providers;

use App\Modules\PublicPortal\Models\Cms\CmsBanner;
use App\Modules\PublicPortal\Policies\CmsBannerPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class CmsBannerManagementServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Register even outside local/testing so the policy denies access there.
        Gate::policy(CmsBanner::class, CmsBannerPolicy::class);
        if (!\App\Modules\PublicPortal\Services\Cms\CmsAccess::enabled()) {
            return;
        }
        $module = dirname(__DIR__);
        $this->loadViewsFrom($module.'/resources/views/cms', 'gef-cms');
        $this->loadRoutesFrom($module.'/routes/cms-banners.php');
    }
}
