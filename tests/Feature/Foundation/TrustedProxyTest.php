<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Which proxy headers the app believes (config/trustedproxy.php). Rate limits,
| such as the CSV download's, count per visitor address, so a visitor must not
| be able to choose theirs. Each request below arrives from 100.64.0.9, an
| address like those of Railway's proxies.
*/

function behindRailwayEdge(): void
{
    config(['trustedproxy.proxies' => '*', 'trustedproxy.client_ip_header' => 'X-Real-IP']);
}

/**
 * Reads config/trustedproxy.php as it would load with these variables set.
 *
 * @param  array<string, string>  $environment
 * @return array<string, mixed>
 */
function trustedProxySettingsWhere(array $environment): array
{
    $saved = [$_SERVER, $_ENV];

    foreach (['RAILWAY_ENVIRONMENT_ID', 'TRUSTED_PROXIES', 'TRUSTED_PROXY_CLIENT_IP_HEADER'] as $name) {
        unset($_SERVER[$name], $_ENV[$name]);

        if (isset($environment[$name])) {
            $_SERVER[$name] = $_ENV[$name] = $environment[$name];
        }
    }

    try {
        return require base_path('config/trustedproxy.php');
    } finally {
        [$_SERVER, $_ENV] = $saved;
    }
}

beforeEach(function () {
    Route::get('/_proxy-check', fn (Request $request) => [
        'ip' => $request->ip(),
        'secure' => $request->isSecure(),
        'host' => $request->getHost(),
    ]);

    $this->withServerVariables(['REMOTE_ADDR' => '100.64.0.9']);
});

it('trusts Railway\'s edge only where Railway runs the app', function () {
    expect(trustedProxySettingsWhere([]))->toBe(['proxies' => null, 'client_ip_header' => null])
        ->and(trustedProxySettingsWhere(['RAILWAY_ENVIRONMENT_ID' => 'f3c1']))
        ->toBe(['proxies' => '*', 'client_ip_header' => 'X-Real-IP']);
});

it('lets another hosting name its own proxies and header', function () {
    expect(trustedProxySettingsWhere([
        'RAILWAY_ENVIRONMENT_ID' => 'f3c1',
        'TRUSTED_PROXIES' => '10.0.0.0/8',
        'TRUSTED_PROXY_CLIENT_IP_HEADER' => 'X-Client-IP',
    ]))->toBe(['proxies' => '10.0.0.0/8', 'client_ip_header' => 'X-Client-IP']);
});

it('believes no proxy header when no proxy is trusted', function () {
    config(['trustedproxy.proxies' => null, 'trustedproxy.client_ip_header' => 'X-Real-IP']);

    $this->withHeaders([
        'X-Real-IP' => '203.0.113.7',
        'X-Forwarded-For' => '198.51.100.9',
        'X-Forwarded-Proto' => 'https',
    ])->getJson('/_proxy-check')
        ->assertJsonPath('ip', '100.64.0.9')
        ->assertJsonPath('secure', false);
});

it('takes the visitor\'s address from X-Real-IP behind Railway\'s edge, whatever X-Forwarded-For says', function () {
    behindRailwayEdge();

    $this->withHeaders([
        'X-Real-IP' => '203.0.113.7',
        'X-Forwarded-For' => '198.51.100.9',
        'X-Forwarded-Proto' => 'https',
        'X-Forwarded-Host' => 'attacker.example',
    ])->getJson('/_proxy-check')
        ->assertJsonPath('ip', '203.0.113.7')
        ->assertJsonPath('secure', true)
        ->assertJsonMissing(['host' => 'attacker.example']);
});

it('accepts an IPv6 visitor address', function () {
    behindRailwayEdge();

    $this->withHeaders(['X-Real-IP' => '2001:db8::7'])->getJson('/_proxy-check')
        ->assertJsonPath('ip', '2001:db8::7');
});

it('keeps the proxy\'s address when X-Real-IP is not one address', function (?string $realIp) {
    behindRailwayEdge();

    $this->withHeaders(array_filter([
        'X-Real-IP' => $realIp,
        'X-Forwarded-For' => '198.51.100.9',
    ], fn (?string $value) => $value !== null))->getJson('/_proxy-check')
        ->assertJsonPath('ip', '100.64.0.9');
})->with([
    'missing' => [null],
    'empty' => [''],
    'not an address' => ['visitor'],
    'a list' => ['203.0.113.7, 198.51.100.9'],
    'with a port' => ['203.0.113.7:4431'],
]);

it('reads the last X-Forwarded-For address from a trusted proxy that names no header', function () {
    config(['trustedproxy.proxies' => '*', 'trustedproxy.client_ip_header' => null]);

    $this->withHeaders(['X-Forwarded-For' => '198.51.100.9, 203.0.113.7'])->getJson('/_proxy-check')
        ->assertJsonPath('ip', '203.0.113.7');
});

it('ignores the headers of a proxy that is not on the list', function () {
    config(['trustedproxy.proxies' => '10.0.0.0/8', 'trustedproxy.client_ip_header' => 'X-Real-IP']);

    $this->withHeaders(['X-Real-IP' => '203.0.113.7', 'X-Forwarded-For' => '198.51.100.9'])
        ->getJson('/_proxy-check')
        ->assertJsonPath('ip', '100.64.0.9');
});

it('counts the download limit per visitor behind Railway\'s edge', function () {
    behindRailwayEdge();
    $download = fn (string $visitor, string $claimed = '198.51.100.9') => $this
        ->withHeaders(['X-Real-IP' => $visitor, 'X-Forwarded-For' => $claimed])
        ->get('/portal/projects/export');

    for ($count = 1; $count <= 30; $count++) {
        $download('203.0.113.7')->assertOk();
    }

    $download('203.0.113.7')->assertTooManyRequests();
    $download('203.0.113.7', '198.51.100.10')->assertTooManyRequests();
    $download('203.0.113.8')->assertOk();
});

it('does not let a visitor reset the download limit with made-up headers', function () {
    config(['trustedproxy.proxies' => null, 'trustedproxy.client_ip_header' => null]);
    $download = fn (int $count) => $this
        ->withHeaders(['X-Real-IP' => "203.0.113.{$count}", 'X-Forwarded-For' => "198.51.100.{$count}"])
        ->get('/portal/projects/export');

    for ($count = 1; $count <= 30; $count++) {
        $download($count)->assertOk();
    }

    $download(31)->assertTooManyRequests();
});
