<?php

namespace App\Providers\Filament;

use App\Modules\AnalyticsIntelligence\Filament\Widgets\PortfolioByAgency;
use App\Modules\AnalyticsIntelligence\Filament\Widgets\PortfolioByCycle;
use App\Modules\AnalyticsIntelligence\Filament\Widgets\PortfolioByFocalArea;
use App\Modules\AnalyticsIntelligence\Filament\Resources\UpdateRequests\UpdateRequestResource;
use App\Modules\AnalyticsIntelligence\Filament\Widgets\PortfolioOverview;
use App\Modules\AnalyticsIntelligence\Filament\Widgets\RiskFlagsTable;
use App\Modules\AnalyticsIntelligence\Filament\Widgets\StarTable;
use App\Modules\AnalyticsIntelligence\Filament\Widgets\StarUseNotEnteredTable;
use App\Modules\AnalyticsIntelligence\Filament\Widgets\UncheckedProjectsTable;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\ApprovalResource;
use App\Modules\BusinessProcesses\Filament\Resources\NoticeDeliveries\NoticeDeliveryResource;
use App\Modules\IdentityAdministration\Access\TwoFactorRequirement;
use App\Modules\IdentityAdministration\Filament\Pages\Auth\AcceptInvitation;
use App\Modules\IdentityAdministration\Filament\Pages\Auth\EditStaffProfile;
use App\Modules\IdentityAdministration\Filament\Pages\Auth\RequestStaffPasswordReset;
use App\Modules\IdentityAdministration\Filament\Pages\Auth\StaffLogin;
use App\Modules\IdentityAdministration\Filament\Resources\AuditLog\AuditLogResource;
use App\Modules\IdentityAdministration\Filament\Resources\Users\UserResource;
use App\Modules\IdentityAdministration\Http\Middleware\EnsureStaffIsActive;
use App\Modules\IdentityAdministration\Http\Middleware\SignOutIdleStaff;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;
use App\Modules\ProjectPortfolio\Filament\Resources\ReviewItems\ReviewItemResource;
use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunResource;
use App\Modules\PublicPortal\Filament\Resources\CmsPages\CmsPageResource;
use App\Shared\DemoAuth\Http\Middleware\DemoAuthOnly;
use App\Modules\PublicPortal\Filament\Resources\CmsArticles\CmsArticleResource;
use App\Modules\PublicPortal\Filament\Resources\CmsCategories\CmsCategoryResource;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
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
use Illuminate\Support\Facades\Route;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use App\Modules\PublicPortal\Filament\Resources\CmsBanners\CmsBannerResource;



final class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        // Joshua's CMS screens stay on local machines until he opens them
        // (step 5, decision 2). The panel itself opens everywhere.
        $cmsIsOpen = $this->app->environment(['local', 'testing']);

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
            ->navigationGroups(['Content management', 'Website configuration', 'Governance', 'Projects', 'Users and access'])
            ->colors([
                'primary' => '#005833',
            ])
            ->darkMode(false)
            ->sidebarCollapsibleOnDesktop()
            ->strictAuthorization()
            ->databaseTransactions()
            ->unsavedChangesAlerts()
            ->broadcasting(false)

            // Each person's own notices (step 9d, J2), from Laravel's notifications table.
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')

            // Staff sign-in (F07, step 5): one login, two-factor required,
            // invitations instead of sign-up.
            ->login(StaffLogin::class)
            ->passwordReset(RequestStaffPasswordReset::class)
            ->profile(EditStaffProfile::class, isSimple: false)
            ->multiFactorAuthentication(
                [AppAuthentication::make()->recoverable()->codeWindow(2)],
                isRequired: fn (): bool => $this->app->make(TwoFactorRequirement::class)->isRequired(),
            )
            ->livewireComponents([AcceptInvitation::class])
            ->routes(fn () => Route::get('invitation/accept', AcceptInvitation::class)
                ->middleware('signed')
                ->name('auth.invitation.accept')) // StaffInvitations::ROUTE

            ->pages([
                Dashboard::class,
            ])

            ->resources([
                ...($cmsIsOpen ? [
                    CmsPageResource::class,
                    CmsArticleResource::class,
                    CmsCategoryResource::class,
                    CmsBannerResource::class,
                    \App\Modules\PublicPortal\Filament\Resources\CmsMenus\CmsMenuResource::class,
                    \App\Modules\PublicPortal\Filament\Resources\CmsSettings\CmsSettingResource::class,
                    \App\Modules\PublicPortal\Filament\Resources\CmsActivityLogs\CmsActivityLogResource::class,
                    \App\Modules\PublicPortal\Filament\Resources\CmsMediaAssets\CmsMediaAssetResource::class,
                ] : []),

                // Ours (F01 step 6, F07 step 5b, F04 step 9, F05 step 10d): everywhere, for the roles their policies allow.
                ApprovalResource::class,
                ProjectResource::class,
                SyncRunResource::class,
                ReviewItemResource::class,
                UserResource::class,
                AuditLogResource::class,
                NoticeDeliveryResource::class,
                UpdateRequestResource::class,
            ])

            ->widgets([
                ...($cmsIsOpen ? [EditorialOverview::class] : []),

                // Ours (F05 steps 10b, 10c and 10e, agreed with Joshua as J1): everywhere,
                // each shown only to those who may see the dashboard (dashboard.view).
                PortfolioOverview::class,
                RiskFlagsTable::class,
                UncheckedProjectsTable::class,
                PortfolioByCycle::class,
                PortfolioByFocalArea::class,
                PortfolioByAgency::class,
                StarTable::class,
                StarUseNotEnteredTable::class,
            ])

            ->middleware([
                // Staff pages, the login included, are never indexed or cached.
                DemoAuthOnly::class,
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

            // Deactivated and idle staff are signed out before Filament checks
            // the session, so they land on the login page with the reason.
            ->authMiddleware([
                EnsureStaffIsActive::class,
                SignOutIdleStaff::class,
                Authenticate::class,
            ], isPersistent: true);
    }
}
