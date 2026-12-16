<?php
namespace App\Modules\PublicPortal\Providers;

use Illuminate\Support\ServiceProvider;

final class CmsPublicationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (!$this->app->environment(['local','testing'])) return;
        $module=dirname(__DIR__);
        $this->loadViewsFrom($module.'/resources/views/cms','gef-cms-release');
        $this->loadRoutesFrom($module.'/routes/cms-publication.php');
    }
}
