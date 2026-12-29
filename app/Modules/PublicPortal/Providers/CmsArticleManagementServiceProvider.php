<?php
namespace App\Modules\PublicPortal\Providers;

use App\Modules\PublicPortal\Models\Cms\CmsArticle;
use App\Modules\PublicPortal\Models\Cms\CmsCategory;
use App\Modules\PublicPortal\Policies\CmsArticlePolicy;
use App\Modules\PublicPortal\Policies\CmsCategoryPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class CmsArticleManagementServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(CmsArticle::class, CmsArticlePolicy::class);
        Gate::policy(CmsCategory::class, CmsCategoryPolicy::class);
        if (!\App\Modules\PublicPortal\Services\Cms\CmsAccess::enabled()) {
            return;
        }
        $module = dirname(__DIR__);
        $this->loadViewsFrom($module.'/resources/views/cms', 'gef-cms-articles');
        $this->loadRoutesFrom($module.'/routes/cms-articles.php');
    }
}
