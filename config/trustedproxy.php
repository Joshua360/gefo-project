<?php

/*
| Which proxies in front of the app are believed about the visitor. Laravel's
| TrustProxies middleware reads `proxies`, and App\Http\Middleware\
| UseProxyClientIpHeader reads `client_ip_header`. Rate limits, such as the CSV
| download's, count per visitor address, so a visitor must never be able to
| choose theirs. From a trusted proxy the app reads only X-Forwarded-For and
| X-Forwarded-Proto (bootstrap/app.php).
|
| Railway: every request from the internet passes Railway's edge proxy, which
| replaces any X-Real-IP, X-Forwarded-For and X-Forwarded-Proto the visitor
| sent. Railway publishes no address range for its proxies, doesn't promise how
| many there are, and documents X-Real-IP as the visitor's address. So where
| Railway runs the app (it sets RAILWAY_ENVIRONMENT_ID in every service), the
| app trusts whichever proxy connects and reads X-Real-IP. Agreed for the
| Railway hosting; review it when the production hosting is chosen (O3).
| Requests over Railway's private network skip the edge, so keep only this
| app's own services in its Railway environment.
|
| Anywhere else, no proxy is trusted unless the variables below are set.
*/

$onRailway = filled(env('RAILWAY_ENVIRONMENT_ID'));

return [
    // '*' trusts whichever proxy connects; a comma-separated list trusts only
    // those addresses and ranges. Unset: none, and every request is taken as
    // coming straight from the visitor.
    'proxies' => env('TRUSTED_PROXIES', $onRailway ? '*' : null),

    // The header in which a trusted proxy gives the visitor's address, when
    // that isn't X-Forwarded-For. Unset: X-Forwarded-For.
    'client_ip_header' => env('TRUSTED_PROXY_CLIENT_IP_HEADER', $onRailway ? 'X-Real-IP' : null),
];
