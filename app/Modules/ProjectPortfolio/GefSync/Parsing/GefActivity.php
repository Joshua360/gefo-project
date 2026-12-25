<?php

namespace App\Modules\ProjectPortfolio\GefSync\Parsing;

use App\Modules\ProjectPortfolio\Enums\ProjectStage;

/** One GEF project as its IATI activity describes it, cleaned up. */
final readonly class GefActivity
{
    /**
     * @param  list<string>  $sectors
     * @param  list<AgencyReference>  $implementingAgencies
     * @param  list<string>  $executingPartners
     * @param  list<FeedLocation>  $locations
     * @param  list<FeedDisbursement>  $disbursements  oldest first
     * @param  list<FeedResult>  $results  in GEF's order
     */
    public function __construct(
        public string $feed,
        public string $iatiIdentifier,
        public string $gefProjectId,
        /** The activity's XML, as the parser writes it out: the same input always gives the same text. */
        public string $rawXml,
        public string $sha256,
        /** The date the file was generated: the "GEF data as of" date. */
        public ?string $sourceAsOf,
        public string $title,
        public ?string $description,
        public ProjectStage $stage,
        public ?string $approvalDate,
        public ?string $startDate,
        public ?string $endDate,
        public ?string $grantUsd,
        public ?string $kenyaSharePercent,
        public array $sectors,
        public array $implementingAgencies,
        public array $executingPartners,
        public array $locations,
        public array $disbursements,
        public array $results,
    ) {}
}
