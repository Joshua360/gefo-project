<?php

namespace App\Modules\AnalyticsIntelligence\Figures;

use App\Modules\ProjectPortfolio\Support\KenyasPart;

/**
 * One project's figures for the dashboard, in whole cents: the whole
 * project's, as GEF and the agency give them. $kenyasPart says what of them
 * is Kenya's (J2, G3 and G4), which the totals apply. A null amount is one
 * the project doesn't have, which the totals count separately rather than
 * as zero.
 */
final readonly class ProjectFigures
{
    /**
     * @param  list<string>  $focalAreas  GEF's focal-area names (step 10a)
     * @param  list<int>  $agencyIds  its implementing agencies
     */
    public function __construct(
        public int $projectId,
        public ?int $cycleId,
        public bool $isPublished,
        public array $focalAreas,
        public array $agencyIds,
        public ?int $grantCents,
        public ?int $coFinancingCents,
        public DisbursedFigure $disbursed,
        public KenyasPart $kenyasPart,
    ) {}
}
