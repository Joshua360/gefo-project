<?php

namespace App\Modules\ProjectPortfolio\GefSync\Exceptions;

/** One of GEF's files could not be downloaded, from GEF or from IATI's copy. */
final class FeedUnavailable extends GefSyncException {}
