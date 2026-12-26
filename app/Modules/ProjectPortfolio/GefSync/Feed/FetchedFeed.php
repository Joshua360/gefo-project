<?php

namespace App\Modules\ProjectPortfolio\GefSync\Feed;

use App\Modules\ProjectPortfolio\GefSync\Enums\FeedOrigin;

/** The result of fetching one of GEF's files: its content, or "not modified". */
final readonly class FetchedFeed
{
    private function __construct(
        public string $key,
        public FeedOrigin $origin,
        public ?string $url,
        public bool $notModified,
        public ?string $body,
        public ?string $etag,
        public ?string $lastModified,
    ) {}

    public static function downloaded(string $key, FeedOrigin $origin, ?string $url, string $body, ?string $etag = null, ?string $lastModified = null): self
    {
        return new self($key, $origin, $url, false, $body, $etag, $lastModified);
    }

    /** Also an export the last run already read: gef.org can't answer "not modified", so the run compares the file. */
    public static function notModified(string $key, FeedOrigin $origin, ?string $url): self
    {
        return new self($key, $origin, $url, true, null, null, null);
    }
}
