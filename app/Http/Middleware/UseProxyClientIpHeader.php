<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Takes the visitor's address from a trusted proxy's own header.
 *
 * Some proxies, Railway's edge among them, give the visitor's address in a
 * header such as X-Real-IP and promise nothing about X-Forwarded-For. When
 * config('trustedproxy.client_ip_header') names that header and the request
 * comes from a proxy Laravel's TrustProxies trusts, the header's address
 * replaces X-Forwarded-For, so $request->ip(), the rate limits and the logs
 * see the visitor. If the header doesn't hold exactly one address, the
 * proxy's own address is used instead: never one the visitor chose.
 *
 * Runs after TrustProxies, which decides whether the proxy is trusted.
 */
final class UseProxyClientIpHeader
{
    public function __construct(private readonly Repository $config) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $header = $this->config->get('trustedproxy.client_ip_header');

        if (is_string($header) && $header !== '' && $request->isFromTrustedProxy()) {
            $this->takeClientIpFrom($request, $header);
        }

        return $next($request);
    }

    private function takeClientIpFrom(Request $request, string $header): void
    {
        $address = trim((string) $request->headers->get($header));

        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            $request->headers->remove('X-Forwarded-For');

            return;
        }

        $request->headers->set('X-Forwarded-For', $address);
    }
}
