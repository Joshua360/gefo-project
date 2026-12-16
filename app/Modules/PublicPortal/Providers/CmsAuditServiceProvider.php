<?php

namespace App\Modules\PublicPortal\Providers;

use App\Modules\PublicPortal\Console\CheckCmsReadiness;
use App\Modules\PublicPortal\Models\Cms\CmsActivityLog;
use App\Modules\PublicPortal\Policies\CmsActivityLogPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class CmsAuditServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(CmsActivityLog::class, CmsActivityLogPolicy::class);
        if ($this->app->runningInConsole() && $this->app->environment(['local','testing'])) {
            $this->commands([CheckCmsReadiness::class]);
        }
    }
}
