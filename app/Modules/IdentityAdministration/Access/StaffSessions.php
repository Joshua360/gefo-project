<?php

namespace App\Modules\IdentityAdministration\Access;

use Filament\Facades\Filament;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;

/** Ends a staff member's session and sends them to the staff login. */
final class StaffSessions
{
    /** The session key that tells the login page why someone was signed out. */
    public const string SIGNED_OUT_REASON = 'gef_staff.signed_out_reason';

    public function __construct(private readonly AuthFactory $auth) {}

    /**
     * Signs the current user out, starts a fresh session holding only the
     * reason, and throws, so nothing after the caller runs for this request.
     */
    public function endAndRedirect(Request $request, string $reason): never
    {
        $this->auth->guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->flash(self::SIGNED_OUT_REASON, $reason);
        }

        throw new AuthenticationException($reason, ['web'], $this->loginUrl());
    }

    public function loginUrl(): string
    {
        return (string) Filament::getPanel('admin')->getLoginUrl();
    }
}
