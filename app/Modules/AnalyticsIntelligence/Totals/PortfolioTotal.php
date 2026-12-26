<?php

namespace App\Modules\AnalyticsIntelligence\Totals;

use App\Modules\AnalyticsIntelligence\Figures\DisbursementSource;
use App\Modules\AnalyticsIntelligence\Figures\ProjectFigures;
use App\Modules\ProjectPortfolio\Support\Usd;

/**
 * What a set of projects adds up to, in whole cents. Each amount adds up the
 * projects that have one and counts those that don't, so a gap is shown
 * rather than read as zero (step 10, S1 to S4).
 */
final readonly class PortfolioTotal
{
    /**
     * @param  int  $disbursedOfGrantCents  what the projects with a grant figure have disbursed, to compare with the grant
     * @param  string|null  $oldestFigureOn  the oldest date among the disbursed figures used ("2025-06-30")
     */
    private function __construct(
        public int $projects,
        public int $published,
        public int $grantCents,
        public int $withoutGrant,
        public int $kenyaShareCents,
        public int $withoutKenyaShare,
        public int $coFinancingCents,
        public int $withoutCoFinancing,
        public int $disbursedCents,
        public int $disbursedOfGrantCents,
        public int $fromAgency,
        public int $fromGef,
        public int $withoutDisbursement,
        public ?string $oldestFigureOn,
    ) {}

    /** @param  iterable<ProjectFigures>  $figures */
    public static function of(iterable $figures): self
    {
        $projects = $published = 0;
        $grant = $withoutGrant = $kenyaShare = $withoutKenyaShare = $coFinancing = $withoutCoFinancing = 0;
        $disbursed = $disbursedOfGrant = $fromAgency = $fromGef = $withoutDisbursement = 0;
        $oldest = null;

        foreach ($figures as $project) {
            $projects++;
            $published += $project->isPublished ? 1 : 0;

            if ($project->grantCents === null) {
                $withoutGrant++;
            } else {
                $grant += $project->grantCents;
                $disbursedOfGrant += $project->disbursed->cents;
            }

            if ($project->kenyaShareCents === null) {
                $withoutKenyaShare++;
            } else {
                $kenyaShare += $project->kenyaShareCents;
            }

            if ($project->coFinancingCents === null) {
                $withoutCoFinancing++;
            } else {
                $coFinancing += $project->coFinancingCents;
            }

            $disbursed += $project->disbursed->cents;

            match ($project->disbursed->source) {
                DisbursementSource::Agency => $fromAgency++,
                DisbursementSource::Gef => $fromGef++,
                DisbursementSource::None => $withoutDisbursement++,
            };

            $asOf = $project->disbursed->asOf;

            if ($asOf !== null && ($oldest === null || $asOf < $oldest)) {
                $oldest = $asOf;
            }
        }

        return new self(
            $projects, $published,
            $grant, $withoutGrant, $kenyaShare, $withoutKenyaShare, $coFinancing, $withoutCoFinancing,
            $disbursed, $disbursedOfGrant, $fromAgency, $fromGef, $withoutDisbursement, $oldest,
        );
    }

    /**
     * What share of the grant is disbursed, "23.4%", counting only the
     * projects that have a grant figure; null when none has.
     */
    public function disbursedShare(): ?string
    {
        return $this->projects === $this->withoutGrant ? null : Usd::share($this->disbursedOfGrantCents, $this->grantCents);
    }
}
