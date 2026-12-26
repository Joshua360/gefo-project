<?php

namespace App\Modules\ProjectPortfolio\GefSync\Database;

use App\Modules\ProjectPortfolio\Enums\FocalArea;
use App\Modules\ProjectPortfolio\Enums\FundingSource;
use App\Modules\ProjectPortfolio\Enums\GefProjectType;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;

/**
 * One of the configured country's projects in GEF's project database
 * export, its values checked and cleaned (D21).
 */
final readonly class GefDatabaseProject
{
    /**
     * @param  list<string>  $countries  the countries GEF lists, without "Regional", "Global" or region names
     * @param  list<FocalArea>  $focalAreas  in the portal's order; empty when GEF lists none
     * @param  list<string>  $agencies  the GEF agencies' names, as GEF writes them
     * @param  array<string, string>  $source  the row as GEF wrote it, by column
     */
    public function __construct(
        public string $gefProjectId,
        public string $title,
        public array $countries,
        public ProjectScope $scope,
        public array $focalAreas,
        public GefProjectType $type,
        public array $agencies,
        /** US dollars with two decimals, or null when GEF gives none. */
        public ?string $grantUsd,
        public ?string $coFinancingUsd,
        /** Null until GEF approves the concept: "Concept Proposed" or "Received by GEF Secretariat" (G2). */
        public ?ProjectStage $stage,
        /** The status as GEF words it. */
        public string $gefStatus,
        /** GEF's fiscal year of approval, such as 2026; null when GEF gives none. */
        public ?int $approvalYear,
        public ?FundingSource $fundingSource,
        /** The portal's code for GEF's period, such as "GEF-8" or "PILOT". */
        public ?string $cycleCode,
        public array $source,
    ) {}
}
