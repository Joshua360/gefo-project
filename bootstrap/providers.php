<?php

return [
    App\Modules\PublicPortal\Providers\PublicPortalDemoDataServiceProvider::class,
    App\Modules\PublicPortal\Providers\PublicPortalServiceProvider::class,
    App\Providers\AppServiceProvider::class,
    App\Shared\DemoAuth\Providers\DemoAuthServiceProvider::class,
    App\Modules\PublicPortal\Providers\PublicPortalPresentationServiceProvider::class,
    App\Providers\Filament\AdminPanelProvider::class,
    App\Modules\PublicPortal\Providers\CmsArticleManagementServiceProvider::class,
    App\Modules\PublicPortal\Providers\CmsBannerManagementServiceProvider::class,
    App\Modules\PublicPortal\Providers\CmsSiteConfigurationServiceProvider::class,
    App\Modules\PublicPortal\Providers\CmsPublicationServiceProvider::class,
    App\Modules\PublicPortal\Providers\CmsPageManagementServiceProvider::class,
    App\Modules\PublicPortal\Providers\CmsAuditServiceProvider::class,
    App\Modules\PublicPortal\Providers\CmsMediaLibraryServiceProvider::class,
    App\Modules\PublicPortal\Providers\CmsPublishedMediaServiceProvider::class,
    App\Modules\IntegratedPlatform\Providers\IntegratedPlatformServiceProvider::class,
    App\Providers\HorizonServiceProvider::class,
    App\Modules\ProjectPortfolio\Providers\ProjectPortfolioServiceProvider::class,
    App\Modules\MonitoringEvaluation\Providers\MonitoringEvaluationServiceProvider::class,
    App\Modules\IdentityAdministration\Providers\IdentityAdministrationServiceProvider::class,
    App\Modules\BusinessProcesses\Providers\BusinessProcessesServiceProvider::class,
    App\Modules\AnalyticsIntelligence\Providers\AnalyticsIntelligenceServiceProvider::class,
];

