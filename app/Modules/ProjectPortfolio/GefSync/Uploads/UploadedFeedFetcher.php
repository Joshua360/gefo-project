<?php

namespace App\Modules\ProjectPortfolio\GefSync\Uploads;

use App\Modules\ProjectPortfolio\GefSync\Enums\FeedOrigin;
use App\Modules\ProjectPortfolio\GefSync\Feed\FeedFetcher;
use App\Modules\ProjectPortfolio\GefSync\Feed\FeedSource;
use App\Modules\ProjectPortfolio\GefSync\Feed\FetchedFeed;
use App\Modules\ProjectPortfolio\GefSync\Feed\KnownVersion;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncUpload;

/**
 * Serves the IATI files uploaded for a run in place of GEF's host, and
 * downloads the ones not uploaded as any run does.
 */
final readonly class UploadedFeedFetcher implements FeedFetcher
{
    /** @param  array<string, SyncUpload>  $uploads  by feed */
    private function __construct(
        private array $uploads,
        private FeedFetcher $download,
    ) {}

    public static function forRun(SyncRun $run, FeedFetcher $download): self
    {
        return new self($run->uploads()->get()->keyBy('feed')->all(), $download);
    }

    public function fetch(FeedSource $feed, ?KnownVersion $known): FetchedFeed
    {
        $upload = $this->uploads[$feed->key] ?? null;

        return $upload === null
            ? $this->download->fetch($feed, $known)
            : FetchedFeed::downloaded($feed->key, FeedOrigin::Upload, null, (string) $upload->content);
    }
}
