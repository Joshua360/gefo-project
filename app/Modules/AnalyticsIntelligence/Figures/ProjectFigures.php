<?php

namespace App\Modules\AnalyticsIntelligence\Figures;

/**
 * One project's figures for the dashboard, in whole cents. A null amount is
 * one the project doesn't have, which the totals count separately rather
 * than as zero.
 */
final readonly class ProjectFigures
{
    /**
     * @param  list<string>  $focalAreas  GEF's focal-area names (step 10a)
     * @param  list<int>  $agencyIds  its implementing agencies
     * @param  int|null  $kenyaShareCents  the grant times Kenya's share, for a project in several countries; null when GEF gives no share or no grant
     */
    public function __construct(
        public int $projectId,
        public ?int $cycleId,
        public bool $isPublished,
        public array $focalAreas,
        public array $agencyIds,
        public ?int $grantCents,
        public ?int $kenyaShareCents,
        public ?int $coFinancingCents,
        public DisbursedFigure $disbursed,
    ) {}
}
