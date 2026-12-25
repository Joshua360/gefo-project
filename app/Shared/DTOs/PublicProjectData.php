<?php

namespace App\Shared\DTOs;

/**
 * A published project as the public pages show it.
 *
 * $correctedFields names the properties staff corrected, so their value
 * differs from GEF's (DC3), for a "Differs from GEF" mark: any of title,
 * description, approvalStage, gefGrantUsd, startDate, endDate and
 * implementingAgencies. $inGefFeed is false for a project GEF's public feed
 * doesn't list: one added by hand (DC4) until it is merged with GEF's
 * record, or one that has left the feed. Both added in step 9b (D19).
 */
final readonly class PublicProjectData
{
    /**
     * @param  list<string>  $correctedFields
     */
    public function __construct(
        public string $gefId,
        public string $title,
        public string $cycle,
        public string $description,
        public array $focalAreas,
        public array $implementingAgencies,
        public string $approvalStage,
        public ?string $implementationStatus,
        public ?string $gefGrantUsd = null,
        public ?string $coFinancingUsd = null,
        public ?string $startDate = null,
        public ?string $endDate = null,
        public ?string $sourceAsOf = null,
        public array $correctedFields = [],
        public bool $inGefFeed = true,
    ) {}
}
