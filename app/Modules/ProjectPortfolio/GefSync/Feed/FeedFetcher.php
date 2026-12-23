<?php

namespace App\Modules\ProjectPortfolio\GefSync\Feed;

use App\Modules\ProjectPortfolio\GefSync\Exceptions\FeedUnavailable;

/**
 * Fetches one of GEF's files. Another source of the same activities, such as
 * IATI's Datastore, can be added by implementing this.
 */
interface FeedFetcher
{
    /**
     * Pass the version the last successful run processed to download the file
     * only if it changed since.
     *
     * @throws FeedUnavailable
     */
    public function fetch(FeedSource $feed, ?KnownVersion $known): FetchedFeed;
}
