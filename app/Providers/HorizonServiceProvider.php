<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\StaffAccess;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Who may open the queue dashboard (/horizon) outside APP_ENV=local: the
     * super admin, with two-factor set up (F07, step 5).
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', fn (?User $user = null): bool => $user !== null
            && $this->app->make(StaffAccess::class)->canViewHorizon($user));
    }
}
