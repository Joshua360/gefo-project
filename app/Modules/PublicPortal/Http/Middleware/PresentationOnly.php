<?php

namespace App\Modules\PublicPortal\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PresentationOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Keep preview content out of search engines.
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
