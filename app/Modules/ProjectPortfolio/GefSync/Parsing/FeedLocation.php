<?php

namespace App\Modules\ProjectPortfolio\GefSync\Parsing;

/** A place GEF lists for a project. */
final readonly class FeedLocation
{
    public function __construct(
        public string $name,
        public ?string $latitude,
        public ?string $longitude,
    ) {}
}
