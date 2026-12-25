<?php

namespace App\Modules\MonitoringEvaluation\Filament;

use App\Models\User;
use App\Modules\MonitoringEvaluation\Tracking\TrackingRefused;
use App\Modules\ProjectPortfolio\Models\Project;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * What the tracking tables on a project's page share: who sees them and who
 * changes them (ProjectPolicy), and how a change is tried. The services check
 * everything again; a refusal is shown, keeps the window open and changes
 * nothing.
 */
final class TrackingActions
{
    /** Anyone who may see the project's internal page. */
    public static function canView(Model $project): bool
    {
        return self::allows('viewInternal', $project);
    }

    /** Anyone who may change the project's tracking data. */
    public static function canChange(Model $project): bool
    {
        return self::allows('updateTracking', $project);
    }

    /** @param  Closure(): mixed  $change */
    public static function attempt(Action $action, string $done, Closure $change): void
    {
        try {
            $change();
        } catch (TrackingRefused $refusal) {
            Notification::make()->danger()->title($refusal->getMessage())->send();
            $action->halt();

            return;
        }

        Notification::make()->success()->title($done)->send();
    }

    public static function project(Model $owner): Project
    {
        if (! $owner instanceof Project) {
            throw new AuthorizationException;
        }

        return $owner;
    }

    public static function actor(): User
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User) {
            throw new AuthorizationException;
        }

        return $user;
    }

    /** A form value as text, or null. */
    public static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function allows(string $ability, Model $project): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User
            && $project instanceof Project
            && Gate::forUser($user)->allows($ability, $project);
    }
}
