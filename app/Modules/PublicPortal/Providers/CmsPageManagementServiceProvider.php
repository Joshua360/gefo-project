<?php
namespace App\Modules\PublicPortal\Providers;

use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Policies\CmsPagePolicy;
use App\Modules\PublicPortal\Console\CmsPageQualityAuditCommand;
use App\Modules\PublicPortal\Services\Cms\CmsAccess;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class CmsPageManagementServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Register even outside local/testing so the policy denies access there.
        Gate::policy(CmsPage::class, CmsPagePolicy::class);
        if (!\App\Modules\PublicPortal\Services\Cms\CmsAccess::enabled()) {
            return;
        }
        if ($this->app->runningInConsole() && CmsAccess::isDevelopment()) {
            $this->commands([CmsPageQualityAuditCommand::class]);
        }
        $module = dirname(__DIR__);
        $this->loadViewsFrom($module.'/resources/views/cms', 'gef-cms');
        $this->loadRoutesFrom($module.'/routes/cms-pages.php');
    }
}
