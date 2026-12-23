<?php

namespace App\Modules\ProjectPortfolio\GefSync\Parsing;

/** An IATI activity file, split into its activities. */
final readonly class IatiFile
{
    /**
     * @param  list<string>  $activities  each activity's XML, as the parser writes it out
     */
    public function __construct(
        public string $version,
        /** The generated-datetime attribute, as written in the file. */
        public ?string $generatedAt,
        public array $activities,
    ) {}
}
