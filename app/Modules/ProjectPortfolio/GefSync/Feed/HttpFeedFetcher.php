<?php

namespace App\Modules\ProjectPortfolio\GefSync\Feed;

use App\Modules\ProjectPortfolio\GefSync\Enums\FeedOrigin;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\FeedUnavailable;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Number;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Downloads GEF's files over HTTPS: from GEF's host, or from IATI's cached
 * copy when GEF's host fails. Redirects are refused, so a file only ever comes
 * from the configured hosts, and a file over the size limit is abandoned
 * while it downloads.
 */
final readonly class HttpFeedFetcher implements FeedFetcher
{
    /** A generic name for the portal: GEF's and IATI's logs see this. */
    private const string USER_AGENT = 'GEF-Kenya-Portal-Sync/1.0';

    private const int CHUNK_BYTES = 65536;

    public function __construct(
        private HttpFactory $http,
        private GefSyncSettings $settings,
    ) {}

    public function fetch(FeedSource $feed, ?KnownVersion $known): FetchedFeed
    {
        $failures = [];

        foreach ([[FeedOrigin::Gef, $feed->url], [FeedOrigin::IatiCopy, $feed->fallbackUrl]] as [$origin, $url]) {
            try {
                return $this->fetchFrom($feed->key, $origin, $url, $known?->origin === $origin ? $known : null);
            } catch (FeedUnavailable $failure) {
                $failures[] = $failure->getMessage();
            }
        }

        throw new FeedUnavailable("The {$feed->key} file could not be downloaded. ".implode(' ', $failures));
    }

    private function fetchFrom(string $key, FeedOrigin $origin, string $url, ?KnownVersion $known): FetchedFeed
    {
        $headers = array_filter([
            'If-None-Match' => $known?->etag,
            'If-Modified-Since' => $known?->lastModified,
        ]);

        try {
            $response = $this->http
                ->withHeaders($headers)
                ->withUserAgent(self::USER_AGENT)
                ->accept('application/xml, text/xml')
                ->connectTimeout(min(15, $this->settings->timeoutSeconds))
                ->timeout($this->settings->timeoutSeconds)
                ->withOptions(['allow_redirects' => false, 'stream' => true])
                ->get($url);
        } catch (ConnectionException) {
            throw new FeedUnavailable(ucfirst($origin->label()).' could not be reached.');
        }

        if ($response->status() === 304) {
            return FetchedFeed::notModified($key, $origin, $url);
        }

        if ($response->status() !== 200) {
            throw new FeedUnavailable(ucfirst($origin->label())." answered with HTTP {$response->status()}.");
        }

        $body = $this->readWithinLimit($response->toPsrResponse()->getBody(), $origin);

        return FetchedFeed::downloaded(
            key: $key,
            origin: $origin,
            url: $url,
            body: $body,
            etag: $this->header($response->header('ETag')),
            lastModified: $this->header($response->header('Last-Modified')),
        );
    }

    private function readWithinLimit(StreamInterface $stream, FeedOrigin $origin): string
    {
        $body = '';

        while (! $stream->eof()) {
            try {
                $body .= $stream->read(self::CHUNK_BYTES);
            } catch (RuntimeException) {
                throw new FeedUnavailable(sprintf('The download from %s was interrupted.', $origin->label()));
            }

            if (strlen($body) > $this->settings->maxFileBytes) {
                $stream->close();

                throw new FeedUnavailable(sprintf(
                    'The file from %s is larger than the %s limit.',
                    $origin->label(),
                    Number::fileSize($this->settings->maxFileBytes),
                ));
            }
        }

        return $body;
    }

    /** A validator header worth storing: present, printable and not absurdly long. */
    private function header(string $value): ?string
    {
        return $value !== '' && strlen($value) <= 255 && preg_match('/^[\x20-\x7E]+$/', $value) === 1 ? $value : null;
    }
}
