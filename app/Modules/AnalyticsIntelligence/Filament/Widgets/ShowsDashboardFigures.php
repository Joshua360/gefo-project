<?php

namespace App\Modules\AnalyticsIntelligence\Filament\Widgets;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\StaffAccess;
use Filament\Facades\Filament;
use Filament\Support\Components\Attributes\Unexposed;

/**
 * For the dashboard's widgets (step 10b): only those who may see the
 * dashboard (dashboard.view) get them. Filament checks canView() on every
 * request to a widget, not only when the page first loads; viewer() checks
 * again before any figure is read.
 */
trait ShowsDashboardFigures
{
    #[Unexposed]
    public static function canView(): bool
    {
        return self::dashboardViewer() !== null;
    }

    protected function viewer(): User
    {
        $user = self::dashboardViewer();

        abort_if($user === null, 403);

        return $user;
    }

    private static function dashboardViewer(): ?User
    {
        $user = Filament::auth()->user();

        return $user instanceof User && app(StaffAccess::class)->canViewDashboard($user) ? $user : null;
    }
}
