<?php

namespace App\Providers\Filament;

use App\Shared\DemoAuth\Http\Middleware\AuthenticateGefAdmin;
use App\Modules\PublicPortal\Filament\Resources\CmsPages\CmsPageResource;
use App\Modules\PublicPortal\Filament\Resources\CmsArticles\CmsArticleResource;
use App\Modules\PublicPortal\Filament\Resources\CmsCategories\CmsCategoryResource;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use App\Modules\PublicPortal\Filament\Widgets\EditorialOverview;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use App\Modules\PublicPortal\Filament\Resources\CmsBanners\CmsBannerResource;



final class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->authGuard('web')
            ->brandName('GEF Kenya | Administration')
            ->brandLogo(fn () => view('filament.admin.brand'))
            ->brandLogoHeight('2.75rem')
            ->favicon(fn () => \App\Shared\BrandAssets::favicon())
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn () => view('filament.admin.styles'))
            ->sidebarWidth('16.5rem')
            ->maxContentWidth(Width::Full)
            ->navigationGroups(['Content management', 'Website configuration', 'Governance'])
            ->colors([
                'primary' => '#005833',
            ])
            ->darkMode(false)
            ->sidebarCollapsibleOnDesktop()
            ->strictAuthorization()
            ->databaseTransactions()
            ->unsavedChangesAlerts()
            ->broadcasting(false)

            ->pages([
                Dashboard::class,
            ])

            ->resources([
                CmsPageResource::class,
                CmsArticleResource::class,
                CmsCategoryResource::class,
                CmsBannerResource::class,
                \App\Modules\PublicPortal\Filament\Resources\CmsMenus\CmsMenuResource::class,
                \App\Modules\PublicPortal\Filament\Resources\CmsSettings\CmsSettingResource::class,
                \App\Modules\PublicPortal\Filament\Resources\CmsActivityLogs\CmsActivityLogResource::class,
                \App\Modules\PublicPortal\Filament\Resources\CmsMediaAssets\CmsMediaAssetResource::class,
            ])

            ->widgets([
                EditorialOverview::class,
            ])

            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])

            ->authMiddleware([
                AuthenticateGefAdmin::class,
            ], isPersistent: true);
    }
}
