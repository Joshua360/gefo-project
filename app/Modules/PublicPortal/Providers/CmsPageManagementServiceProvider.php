<?php
namespace App\Modules\PublicPortal\Providers;

use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Policies\CmsPagePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class CmsPageManagementServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Register even outside local/testing so the policy denies access there.
        Gate::policy(CmsPage::class, CmsPagePolicy::class);
        if (! $this->app->environment(['local', 'testing'])) {
            return;
        }
        $module = dirname(__DIR__);
        $this->loadViewsFrom($module.'/resources/views/cms', 'gef-cms');
        $this->loadRoutesFrom($module.'/routes/cms-pages.php');
    }
}
