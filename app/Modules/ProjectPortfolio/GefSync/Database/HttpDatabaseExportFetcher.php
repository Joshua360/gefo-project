<?php

namespace App\Modules\ProjectPortfolio\GefSync\Database;

use App\Modules\ProjectPortfolio\GefSync\Enums\FeedOrigin;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\FeedUnavailable;
use App\Modules\ProjectPortfolio\GefSync\Feed\FetchedFeed;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Number;
use Illuminate\Support\Sleep;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Fetches GEF's project database export as a browser without JavaScript
 * would (D21). gef.org prepares the file in steps: its "Download CSV" link
 * starts the work, each progress page asks for the next with a refresh, and
 * the last page links the finished file. The run keeps the cookie gef.org
 * sets for this, as a browser does, and nothing else.
 *
 * It talks only to the link's own host, over https, and follows only
 * gef.org's progress pages and a link to an export file, with a step limit,
 * a time limit, a pause between steps and a size limit on every page.
 */
final readonly class HttpDatabaseExportFetcher implements DatabaseExportFetcher
{
    /** The same generic name as for GEF's IATI files. */
    private const string USER_AGENT = 'GEF-Kenya-Portal-Sync/1.0';

    private const int CHUNK_BYTES = 65536;

    /** A progress page is about 9 KB and the database page about 300 KB. */
    private const int MAX_PAGE_BYTES = 2 * 1024 * 1024;

    private const int MAX_COOKIES = 20;

    private const array REDIRECTS = [301, 302, 303, 307, 308];

    /** A progress page's next step: /batch?id=3161323&op=do_nojs. */
    private const string PROGRESS_PATH = '#^/batch\?id=\d{1,12}&op=[a-z_]{1,20}$#';

    /** The finished file: /sites/default/files/views_data_export/projects_data_export_1/1798305703/projects.csv. */
    private const string FILE_PATH = '#^/sites/default/files/views_data_export/[A-Za-z0-9_]{1,64}/\d{1,12}/[A-Za-z0-9_.-]{1,64}\.csv$#';

    public function __construct(
        private HttpFactory $http,
        private GefSyncSettings $settings,
    ) {}

    public function fetch(DatabaseExportSource $source): FetchedFeed
    {
        try {
            return $this->follow($source);
        } catch (FeedUnavailable $failure) {
            throw new FeedUnavailable("GEF’s project database export could not be fetched from gef.org. {$failure->getMessage()} If this keeps happening, download it from gef.org’s project database in a browser (Download CSV) and upload it on the GEF sync screen.");
        }
    }

    private function follow(DatabaseExportSource $source): FetchedFeed
    {
        $url = $source->url;
        $cookies = [];
        $expectingFile = false;
        $deadline = Date::now()->addSeconds($source->timeLimitSeconds);

        for ($step = 1; ; $step++) {
            if ($step > $source->maxSteps) {
                throw new FeedUnavailable("gef.org hadn’t finished preparing it after {$source->maxSteps} pages, so the run stopped waiting.");
            }

            if (Date::now()->greaterThan($deadline)) {
                throw new FeedUnavailable("gef.org hadn’t finished preparing it after {$source->timeLimitSeconds} seconds, so the run stopped waiting.");
            }

            $response = $this->get($url, $cookies, $expectingFile);
            $cookies = $this->keepCookies($cookies, $response);

            if (in_array($response->status(), self::REDIRECTS, true)) {
                $url = $this->onHost($source, $url, $response->header('Location'));

                continue;
            }

            if ($response->status() !== 200) {
                throw new FeedUnavailable("gef.org answered with HTTP {$response->status()}.");
            }

            if ($expectingFile) {
                return FetchedFeed::downloaded(
                    key: DatabaseExportSource::KEY,
                    origin: FeedOrigin::GefWebsite,
                    url: $url,
                    body: $this->read($response->toPsrResponse()->getBody(), $this->settings->maxFileBytes, 'The export'),
                );
            }

            $page = $this->read($response->toPsrResponse()->getBody(), self::MAX_PAGE_BYTES, 'A page from gef.org');
            $next = $this->link($page, '/<meta\s+http-equiv="refresh"\s+content="\d+;\s*url=([^"]+)"/i');

            if ($next !== null) {
                $url = $this->onHost($source, $url, $next, self::PROGRESS_PATH);
                Sleep::for($source->stepPauseMilliseconds)->milliseconds();

                continue;
            }

            $url = $this->fileLink($source, $page)
                ?? throw new FeedUnavailable('gef.org finished, but its page had no export file to download, so the export may have changed.');
            $expectingFile = true;
        }
    }

    /** @param  array<string, string>  $cookies */
    private function get(string $url, array $cookies, bool $file): Response
    {
        $headers = $cookies === [] ? [] : ['Cookie' => implode('; ', array_map(
            static fn (string $name, string $value): string => "{$name}={$value}",
            array_keys($cookies),
            $cookies,
        ))];

        try {
            return $this->http
                ->withHeaders($headers)
                ->withUserAgent(self::USER_AGENT)
                ->accept($file ? 'text/csv' : 'text/html')
                ->connectTimeout(min(15, $this->settings->timeoutSeconds))
                ->timeout($this->settings->timeoutSeconds)
                ->withOptions(['allow_redirects' => false, 'stream' => true])
                ->get($url);
        } catch (ConnectionException) {
            throw new FeedUnavailable('gef.org could not be reached.');
        }
    }

    /**
     * The cookies gef.org set so far, by name: only each one's name and
     * value, as plain tokens, at most MAX_COOKIES of them. They live for
     * this fetch only.
     *
     * @param  array<string, string>  $cookies
     * @return array<string, string>
     */
    private function keepCookies(array $cookies, Response $response): array
    {
        foreach ($response->toPsrResponse()->getHeader('Set-Cookie') as $line) {
            $pair = explode(';', $line, 2)[0];

            if (preg_match('/^\s*([!#$%&\'*+\-.^_`|~0-9A-Za-z]{1,128})=([\x21\x23-\x2B\x2D-\x3A\x3C-\x5B\x5D-\x7E]{0,4096})\s*$/', $pair, $match) !== 1) {
                continue;
            }

            if ($match[2] === '' || $match[2] === 'deleted') {
                unset($cookies[$match[1]]);
            } elseif (isset($cookies[$match[1]]) || count($cookies) < self::MAX_COOKIES) {
                $cookies[$match[1]] = $match[2];
            }
        }

        return $cookies;
    }

    /** The first address the pattern finds in the page, with its HTML entities decoded. */
    private function link(string $page, string $pattern): ?string
    {
        return preg_match($pattern, $page, $match) === 1 ? html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5) : null;
    }

    /** The first link on the page to an export file on the export's own host. */
    private function fileLink(DatabaseExportSource $source, string $page): ?string
    {
        preg_match_all('/href="([^"]+\.csv)"/i', $page, $matches);

        foreach ($matches[1] as $link) {
            try {
                return $this->onHost($source, $source->url, html_entity_decode($link, ENT_QUOTES | ENT_HTML5), self::FILE_PATH);
            } catch (FeedUnavailable) {
                continue;
            }
        }

        return null;
    }

    /**
     * The address to go to next, refused unless it is on the export's own
     * host, over https, and, when a pattern is given, at a path it allows.
     */
    private function onHost(DatabaseExportSource $source, string $current, string $next, ?string $pathPattern = null): string
    {
        $next = trim($next);

        if (str_starts_with($next, '/') && ! str_starts_with($next, '//')) {
            $next = 'https://'.$source->host().$next;
        }

        $parts = parse_url($next);
        $path = ($parts['path'] ?? '').(isset($parts['query']) ? "?{$parts['query']}" : '');

        $allowed = is_array($parts)
            && ($parts['scheme'] ?? null) === 'https'
            && strtolower($parts['host'] ?? '') === strtolower($source->host())
            && ! isset($parts['port'])
            && ! isset($parts['user'])
            && ! isset($parts['pass'])
            && ! isset($parts['fragment'])
            && ($pathPattern === null || preg_match($pathPattern, $path) === 1);

        if (! $allowed) {
            throw new FeedUnavailable(sprintf('gef.org sent the run from %s to an address it doesn’t follow, so the export may have changed.', parse_url($current, PHP_URL_PATH) ?: '/'));
        }

        return $next;
    }

    private function read(StreamInterface $stream, int $limit, string $what): string
    {
        $body = '';

        while (! $stream->eof()) {
            try {
                $body .= $stream->read(self::CHUNK_BYTES);
            } catch (RuntimeException) {
                throw new FeedUnavailable('The download from gef.org was interrupted.');
            }

            if (strlen($body) > $limit) {
                $stream->close();

                throw new FeedUnavailable(sprintf('%s is larger than the %s limit.', $what, Number::fileSize($limit)));
            }
        }

        return $body;
    }
}
