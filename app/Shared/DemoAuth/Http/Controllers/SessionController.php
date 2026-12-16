<?php

namespace App\Shared\DemoAuth\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

final class SessionController
{
    public function show(): Response
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        return response()->view('gef-demo-auth::login')
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        if (strlen($credentials['password']) > 72 || ! Auth::guard('web')->attempt($credentials)) {
            return back()->withErrors([
                'email' => 'The email or password is incorrect.',
            ])->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('gef.members.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
