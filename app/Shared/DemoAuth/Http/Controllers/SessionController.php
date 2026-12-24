<?php

namespace App\Shared\DemoAuth\Http\Controllers;

use App\Modules\IdentityAdministration\Access\StaffSessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class SessionController
{
    /** The demo login retired in step 5: staff sign in on the admin panel. */
    public function show(StaffSessions $sessions): RedirectResponse
    {
        return redirect()->to($sessions->loginUrl());
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
