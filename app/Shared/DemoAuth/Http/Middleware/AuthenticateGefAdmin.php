<?php

namespace App\Shared\DemoAuth\Http\Middleware;

use Filament\Http\Middleware\Authenticate;
use Illuminate\Support\Facades\Gate;

final class AuthenticateGefAdmin extends Authenticate
{
    protected function authenticate($request, array $guards): void
    {
        abort_unless(\App\Modules\PublicPortal\Services\Cms\CmsAccess::enabled(), 404);

        parent::authenticate($request, $guards);

        Gate::authorize('gef-demo-cms');
    }

    protected function redirectTo($request): ?string
    {
        return url('/login');
    }
}
