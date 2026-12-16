<?php

namespace App\Shared\DemoAuth\Http\Controllers;

use App\Shared\Contracts\PublicProjectCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class MemberPreviewController
{
    public function projects(Request $request, PublicProjectCatalog $catalog): Response
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        // Public catalogue fixtures, NOT an assertion about the member's assignments.
        return $this->page('projects', $request, ['projects' => $catalog->listPublished()]);
    }

    public function notifications(Request $request): Response
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        return $this->page('notifications', $request);
    }

    private function page(string $view, Request $request, array $data = []): Response
    {
        return response()->view('gef-demo-auth::'.$view, ['user' => $request->user('web')] + $data)
            ->header('Cache-Control', 'private, no-store');
    }
}
