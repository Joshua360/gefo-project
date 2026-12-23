<?php

namespace App\Shared\DTOs;

final readonly class PublicCycleData
{
    public function __construct(
        /**
         * Used in URLs and in PublicProjectData::$cycle, e.g. GEF-8: groups of
         * upper-case letters and digits joined by single hyphens, starting
         * with a letter.
         */
        public string $code,
        /** Shown to visitors, e.g. GEF-8 or Pilot phase. */
        public string $name,
    ) {}
}
