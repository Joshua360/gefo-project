<?php

namespace App\Modules\ProjectPortfolio\GefSync\Feed;

use App\Modules\ProjectPortfolio\GefSync\Enums\FeedOrigin;

/** The version of a file the last successful run processed, for "download only if changed". */
final readonly class KnownVersion
{
    public function __construct(
        public FeedOrigin $origin,
        public ?string $etag,
        public ?string $lastModified,
    ) {}
}
