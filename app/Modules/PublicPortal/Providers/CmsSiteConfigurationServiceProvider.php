<?php
namespace App\Modules\PublicPortal\Providers;
use App\Modules\PublicPortal\Models\Cms\CmsMenu;
use App\Modules\PublicPortal\Models\Cms\CmsSetting;
use App\Modules\PublicPortal\Policies\CmsMenuPolicy;
use App\Modules\PublicPortal\Policies\CmsSettingPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
final class CmsSiteConfigurationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(CmsMenu::class,CmsMenuPolicy::class);
        Gate::policy(CmsSetting::class,CmsSettingPolicy::class);
        if (!\App\Modules\PublicPortal\Services\Cms\CmsAccess::enabled()) return;
        $module=dirname(__DIR__);
        $this->loadViewsFrom($module.'/resources/views/cms','gef-cms');
        $this->loadRoutesFrom($module.'/routes/cms-configuration.php');
    }
}
