<?php

namespace App\Modules\ProjectPortfolio\GefSync\Database;

use App\Modules\ProjectPortfolio\GefSync\Exceptions\FeedUnavailable;
use App\Modules\ProjectPortfolio\GefSync\Feed\FetchedFeed;

/** Fetches GEF's project database export (D21). */
interface DatabaseExportFetcher
{
    /**
     * Always the whole file: gef.org prepares it afresh for each download.
     *
     * @throws FeedUnavailable
     */
    public function fetch(DatabaseExportSource $source): FetchedFeed;
}
