<?php

namespace App\Shared\DemoAuth\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class WorkspaceController
{
    public function members(Request $request): Response
    {
        return $this->page('members', $request);
    }

    public function profile(Request $request): Response
    {
        return $this->page('profile', $request);
    }

    public function cms(Request $request): Response
    {
        return $this->page('cms', $request);
    }

    private function page(string $view, Request $request): Response
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        return response()->view('gef-demo-auth::'.$view, ['user' => $request->user('web')])
            ->header('Cache-Control', 'private, no-store');
    }
}
