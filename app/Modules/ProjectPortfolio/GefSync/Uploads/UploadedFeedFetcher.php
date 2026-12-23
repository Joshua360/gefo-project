<?php

namespace App\Modules\ProjectPortfolio\GefSync\Uploads;

use App\Modules\ProjectPortfolio\GefSync\Enums\FeedOrigin;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\FeedUnavailable;
use App\Modules\ProjectPortfolio\GefSync\Feed\FeedFetcher;
use App\Modules\ProjectPortfolio\GefSync\Feed\FeedSource;
use App\Modules\ProjectPortfolio\GefSync\Feed\FetchedFeed;
use App\Modules\ProjectPortfolio\GefSync\Feed\KnownVersion;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncUpload;

/** Serves the files uploaded for a run in place of GEF's host. */
final readonly class UploadedFeedFetcher implements FeedFetcher
{
    /** @param  array<string, SyncUpload>  $uploads  by feed */
    private function __construct(private array $uploads) {}

    public static function forRun(SyncRun $run): self
    {
        return new self($run->uploads()->get()->keyBy('feed')->all());
    }

    public function fetch(FeedSource $feed, ?KnownVersion $known): FetchedFeed
    {
        $upload = $this->uploads[$feed->key] ?? throw new FeedUnavailable("No {$feed->key} file was uploaded for this run.");

        return FetchedFeed::downloaded($feed->key, FeedOrigin::Upload, null, (string) $upload->content);
    }
}
