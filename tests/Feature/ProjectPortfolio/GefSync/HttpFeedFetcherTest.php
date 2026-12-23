<?php

use App\Modules\ProjectPortfolio\GefSync\Enums\FeedOrigin;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\FeedUnavailable;
use App\Modules\ProjectPortfolio\GefSync\Feed\FeedSource;
use App\Modules\ProjectPortfolio\GefSync\Feed\HttpFeedFetcher;
use App\Modules\ProjectPortfolio\GefSync\Feed\KnownVersion;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->feed = new FeedSource('kenya', 'https://gef.example/GEF/KE.xml', 'https://iati.example/gef/gef-ke.xml');
    $this->fetcher = fn (): HttpFeedFetcher => app(HttpFeedFetcher::class);
});

it("downloads GEF's file and keeps its version details", function () {
    Http::fake(['gef.example/*' => Http::response('<iati-activities/>', 200, ['ETag' => '"v1"', 'Last-Modified' => 'Wed, 21 Oct 2026 08:09:28 GMT'])]);

    $file = ($this->fetcher)()->fetch($this->feed, null);

    expect($file->notModified)->toBeFalse()
        ->and($file->origin)->toBe(FeedOrigin::Gef)
        ->and($file->body)->toBe('<iati-activities/>')
        ->and($file->etag)->toBe('"v1"')
        ->and($file->lastModified)->toBe('Wed, 21 Oct 2026 08:09:28 GMT');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://gef.example/GEF/KE.xml'
        && $request->hasHeader('User-Agent', 'GEF-Kenya-Portal-Sync/1.0')
        && ! $request->hasHeader('If-None-Match'));
});

it('asks for the file only if it changed, and reports "not modified"', function () {
    Http::fake(['gef.example/*' => Http::response('', 304)]);

    $file = ($this->fetcher)()->fetch($this->feed, new KnownVersion(FeedOrigin::Gef, '"v1"', 'Wed, 21 Oct 2026 08:09:28 GMT'));

    expect($file->notModified)->toBeTrue()->and($file->body)->toBeNull();
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('If-None-Match', '"v1"')
        && $request->hasHeader('If-Modified-Since', 'Wed, 21 Oct 2026 08:09:28 GMT'));
});

it("doesn't send one host's version details to the other", function () {
    Http::fake(['gef.example/*' => Http::response('<iati-activities/>')]);

    ($this->fetcher)()->fetch($this->feed, new KnownVersion(FeedOrigin::IatiCopy, '"iati-v1"', null));

    Http::assertSent(fn (Request $request): bool => ! $request->hasHeader('If-None-Match'));
});

it("uses IATI's copy when GEF's host fails", function (Closure|Response|PromiseInterface $gefAnswer) {
    Http::fake([
        'gef.example/*' => $gefAnswer,
        'iati.example/*' => Http::response('<iati-activities/>', 200, ['ETag' => '"iati-v1"']),
    ]);

    $file = ($this->fetcher)()->fetch($this->feed, null);

    expect($file->origin)->toBe(FeedOrigin::IatiCopy)
        ->and($file->url)->toBe('https://iati.example/gef/gef-ke.xml')
        ->and($file->etag)->toBe('"iati-v1"');
})->with([
    'a server error' => fn () => Http::response('Service unavailable', 503),
    'no connection' => fn () => Http::failedConnection(),
    // Redirects are refused, so a file only comes from the configured hosts.
    'a redirect elsewhere' => fn () => Http::response('', 302, ['Location' => 'https://elsewhere.example/KE.xml']),
]);

it('reports both failures when neither host gives the file', function () {
    Http::fake(['gef.example/*' => Http::response('', 503), 'iati.example/*' => Http::failedConnection()]);

    expect(fn () => ($this->fetcher)()->fetch($this->feed, null))->toThrow(
        FeedUnavailable::class,
        "The kenya file could not be downloaded. GEF's host answered with HTTP 503. IATI's cached copy could not be reached.",
    );
    Http::assertSentCount(2);
});

it('abandons a file larger than the limit', function () {
    config(['gef_sync.max_file_bytes' => 1024]);
    app()->forgetInstance(GefSyncSettings::class);
    Http::fake(fn () => Http::response(str_repeat('x', 1025)));

    expect(fn () => ($this->fetcher)()->fetch($this->feed, null))->toThrow(FeedUnavailable::class, 'larger than the 1 KB limit');
});

it('accepts only https addresses for the files', function (string $url) {
    expect(fn () => new FeedSource('kenya', $url, 'https://iati.example/gef-ke.xml'))->toThrow(InvalidArgumentException::class, 'https');
})->with(['plain http' => 'http://gef.example/KE.xml', 'a local file' => 'file:///etc/passwd', 'no host' => 'https:///KE.xml']);
