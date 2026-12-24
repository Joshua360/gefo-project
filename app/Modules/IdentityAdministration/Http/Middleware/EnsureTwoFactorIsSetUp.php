<?php

namespace App\Modules\IdentityAdministration\Http\Middleware;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\TwoFactorRequirement;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For signed-in pages outside the admin panel, such as Joshua's /platform
 * previews: until two-factor is set up, send the person to the panel's set-up
 * page. Filament does the same for the panel's own pages.
 */
final class EnsureTwoFactorIsSetUp
{
    public function __construct(private readonly TwoFactorRequirement $twoFactor) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $this->twoFactor->isMetBy($user)) {
            return redirect()->guest((string) Filament::getPanel('admin')->getSetUpRequiredMultiFactorAuthenticationUrl());
        }

        return $next($request);
    }
}
