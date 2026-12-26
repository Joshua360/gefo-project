<?php

namespace Tests\Feature\ProjectPortfolio\GefSync;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Stands in for GEF's host, IATI's copy and gef.org. The first two serve
 * the trimmed real IATI files in tests/Fixtures/GefFeed, with an ETag, and
 * answer "not modified" when the file hasn't changed. gef.org prepares the
 * project database export as the real one does: its Download CSV link sets
 * a session cookie and starts the work, two progress pages follow, and the
 * database page then links the file, a trimmed real export. Without the
 * cookie the progress pages answer 404, as gef.org's do. Tests edit $files,
 * $export and $down between runs.
 */
final class FakeGefHosts
{
    /** @var array<string, string> the IATI files served, by feed */
    public array $files;

    /** The project database export gef.org serves. */
    public string $export;

    /** @var list<string> hosts that answer 503 */
    public array $down = [];

    public const string GEF_HOST = 'd2mxkr7359ifh6.cloudfront.net';

    public const string IATI_HOST = 'bulk-data.iatistandard.org';

    public const string GEF_WEBSITE_HOST = 'www.thegef.org';

    public const string EXPORT_FILE = '/sites/default/files/views_data_export/projects_data_export_1/1798305703/projects.csv';

    private const string SESSION = 'SSESS705ec957=fake-session';

    private function __construct()
    {
        $this->files = self::fixtures();
        $this->export = self::exportFixture();
    }

    public static function install(): self
    {
        $hosts = new self;

        Http::preventStrayRequests();
        Http::fake(static fn (Request $request): PromiseInterface => $hosts->respond($request));
        // gef.org's progress pages are a second apart; tests don't wait.
        Sleep::fake();

        return $hosts;
    }

    /** @return array<string, string> the trimmed real IATI files, by feed */
    public static function fixtures(): array
    {
        $folder = dirname(__DIR__, 3).'/Fixtures/GefFeed';

        return [
            'kenya' => (string) file_get_contents("{$folder}/kenya.xml"),
            'regional' => (string) file_get_contents("{$folder}/regional.xml"),
        ];
    }

    /** The trimmed real project database export: 23 rows, 15 of them Kenyan. */
    public static function exportFixture(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3).'/Fixtures/GefFeed/database.csv');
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

        if ($host === self::GEF_WEBSITE_HOST) {
            return $this->gefWebsite($request);
        }

        $body = $this->files[preg_match('/KE\.xml|gef-ke\.xml/', $request->url()) === 1 ? 'kenya' : 'regional'];
        $etag = '"'.hash('sha256', $host.$body).'"';

        return $request->hasHeader('If-None-Match', $etag)
            ? Http::response('', 304)
            : Http::response($body, 200, ['ETag' => $etag]);
    }

    private function gefWebsite(Request $request): PromiseInterface
    {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $query = (string) parse_url($request->url(), PHP_URL_QUERY);
        $hasSession = str_contains($request->header('Cookie')[0] ?? '', self::SESSION);

        return match (true) {
            $path === '/projects-operations/database/export' => Http::response('', 302, [
                'Location' => 'https://'.self::GEF_WEBSITE_HOST.'/batch?id=7&op=start',
                'Set-Cookie' => self::SESSION.'; path=/; secure; HttpOnly',
            ]),
            $path === '/batch' && ! $hasSession => Http::response('<html><title>Page not found</title></html>', 404),
            $path === '/batch' && $query === 'id=7&op=start' => Http::response(self::progressPage('do_nojs')),
            $path === '/batch' && $query === 'id=7&op=do_nojs' => Http::response(self::progressPage('finished')),
            $path === '/batch' && $query === 'id=7&op=finished' => Http::response('', 302, ['Location' => 'https://'.self::GEF_WEBSITE_HOST.'/projects-operations/database']),
            $path === '/projects-operations/database' => Http::response('<html><body><a href="/projects-operations/database/export?page&amp;_format=csv">Download CSV</a><div class="messages">Export complete. Download the file <a href="'.self::EXPORT_FILE.'">here</a>.</div></body></html>'),
            $path === self::EXPORT_FILE => Http::response($this->export, 200, ['Content-Type' => 'text/csv']),
            default => Http::response('Not found', 404),
        };
    }

    private static function progressPage(string $next): string
    {
        return '<!DOCTYPE html><html><head><meta http-equiv="Refresh" content="0; URL=/batch?id=7&amp;op='.$next.'" /></head>'
            .'<body><div class="progress" aria-valuenow="50">50%</div></body></html>';
    }
}
