<?php

namespace App\Shared\DemoAuth\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class DemoAuthOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        // Defense in depth if someone copies a local route cache into another environment.
        abort_unless(app()->environment(['local', 'testing']), 404);

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
