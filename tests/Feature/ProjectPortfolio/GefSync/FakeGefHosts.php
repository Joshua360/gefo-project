<?php

namespace Tests\Feature\ProjectPortfolio\GefSync;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Stands in for GEF's host and IATI's copy: both serve the trimmed real files
 * in tests/Fixtures/GefFeed, with an ETag, and answer "not modified" when the
 * file hasn't changed. Tests edit $files and $down between runs.
 */
final class FakeGefHosts
{
    /** @var array<string, string> the files served, by feed */
    public array $files;

    /** @var list<string> hosts that answer 503 */
    public array $down = [];

    public const string GEF_HOST = 'd2mxkr7359ifh6.cloudfront.net';

    public const string IATI_HOST = 'bulk-data.iatistandard.org';

    private function __construct()
    {
        $this->files = self::fixtures();
    }

    public static function install(): self
    {
        $hosts = new self;

        Http::preventStrayRequests();
        Http::fake(static fn (Request $request): PromiseInterface => $hosts->respond($request));

        return $hosts;
    }

    /** @return array<string, string> the trimmed real files, by feed */
    public static function fixtures(): array
    {
        $folder = dirname(__DIR__, 3).'/Fixtures/GefFeed';

        return [
            'kenya' => (string) file_get_contents("{$folder}/kenya.xml"),
            'regional' => (string) file_get_contents("{$folder}/regional.xml"),
        ];
    }

    public function allDown(): void
    {
        $this->down = [self::GEF_HOST, self::IATI_HOST];
    }

    private function respond(Request $request): PromiseInterface
    {
        $host = (string) parse_url($request->url(), PHP_URL_HOST);

        if (in_array($host, $this->down, true)) {
            return Http::response('Service unavailable', 503);
        }

        $body = $this->files[preg_match('/KE\.xml|gef-ke\.xml/', $request->url()) === 1 ? 'kenya' : 'regional'];
        $etag = '"'.hash('sha256', $host.$body).'"';

        return $request->hasHeader('If-None-Match', $etag)
            ? Http::response('', 304)
            : Http::response($body, 200, ['ETag' => $etag]);
    }
}
