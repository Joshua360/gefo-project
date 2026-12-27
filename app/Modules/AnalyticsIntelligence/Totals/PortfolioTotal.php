<?php

namespace App\Modules\AnalyticsIntelligence\Totals;

use App\Modules\AnalyticsIntelligence\Figures\DisbursementSource;
use App\Modules\AnalyticsIntelligence\Figures\ProjectFigures;
use App\Modules\ProjectPortfolio\Enums\KenyaCount;
use App\Modules\ProjectPortfolio\Support\Usd;

/**
 * What a set of projects adds up to, in whole cents (step 10, S1 to S4).
 *
 * The amounts count Kenya's money once (step 3e, G3 and G4, replacing S2):
 * a national project's in full, and a shared project's by the share GEF
 * gives Kenya, the grant, co-financing and disbursement alike, so the
 * disbursed share stays the project's own. Each amount adds up the counted
 * projects that have one and counts those that don't, so a gap is shown
 * rather than read as zero. Shared projects without Kenya's share, and
 * programmes (PFDs), are counted apart with their whole grants, never in
 * the totals.
 */
final readonly class PortfolioTotal
{
    /**
     * @param  int  $projects  every project, the ones listed apart and the programmes included
     * @param  int  $counted  the projects whose money the totals count
     * @param  int  $byShare  those of them counted by Kenya's share
     * @param  int  $disbursedOfGrantCents  what the counted projects with a grant figure have disbursed, to compare with the grant
     * @param  string|null  $oldestFigureOn  the oldest date among the disbursed figures used ("2025-06-30")
     * @param  int  $apart  shared projects without Kenya's share, listed apart
     * @param  int  $apartGrantCents  their whole grants
     * @param  int  $programmes  programmes (PFDs), never counted
     * @param  int  $programmeGrantCents  their whole grants
     */
    private function __construct(
        public int $projects,
        public int $published,
        public int $counted,
        public int $byShare,
        public int $grantCents,
        public int $withoutGrant,
        public int $coFinancingCents,
        public int $withoutCoFinancing,
        public int $disbursedCents,
        public int $disbursedOfGrantCents,
        public int $fromAgency,
        public int $fromGef,
        public int $withoutDisbursement,
        public ?string $oldestFigureOn,
        public int $apart,
        public int $apartGrantCents,
        public int $apartWithoutGrant,
        public int $programmes,
        public int $programmeGrantCents,
        public int $programmesWithoutGrant,
    ) {}

    /** @param  iterable<ProjectFigures>  $figures */
    public static function of(iterable $figures): self
    {
        $projects = $published = $counted = $byShare = 0;
        $grant = $withoutGrant = $coFinancing = $withoutCoFinancing = 0;
        $disbursed = $disbursedOfGrant = $fromAgency = $fromGef = $withoutDisbursement = 0;
        $apart = $apartGrant = $apartWithoutGrant = $programmes = $programmeGrant = $programmesWithoutGrant = 0;
        $oldest = null;

        foreach ($figures as $project) {
            $projects++;
            $published += $project->isPublished ? 1 : 0;
            $part = $project->kenyasPart;

            if ($part->count === KenyaCount::Apart) {
                $apart++;
                $apartGrant += $project->grantCents ?? 0;
                $apartWithoutGrant += $project->grantCents === null ? 1 : 0;

                continue;
            }

            if ($part->count === KenyaCount::Programme) {
                $programmes++;
                $programmeGrant += $project->grantCents ?? 0;
                $programmesWithoutGrant += $project->grantCents === null ? 1 : 0;

                continue;
            }

            $counted++;
            $byShare += $part->count === KenyaCount::ByShare ? 1 : 0;
            $projectGrant = $part->part($project->grantCents);
            $projectCoFinancing = $part->part($project->coFinancingCents);
            $projectDisbursed = $part->part($project->disbursed->cents) ?? 0;

            if ($projectGrant === null) {
                $withoutGrant++;
            } else {
                $grant += $projectGrant;
                $disbursedOfGrant += $projectDisbursed;
            }

            if ($projectCoFinancing === null) {
                $withoutCoFinancing++;
            } else {
                $coFinancing += $projectCoFinancing;
            }

            $disbursed += $projectDisbursed;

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
            $projects, $published, $counted, $byShare,
            $grant, $withoutGrant, $coFinancing, $withoutCoFinancing,
            $disbursed, $disbursedOfGrant, $fromAgency, $fromGef, $withoutDisbursement, $oldest,
            $apart, $apartGrant, $apartWithoutGrant, $programmes, $programmeGrant, $programmesWithoutGrant,
        );
    }

    /**
     * What share of the grant is disbursed, "23.4%", counting only the
     * counted projects that have a grant figure; null when none has.
     */
    public function disbursedShare(): ?string
    {
        return $this->counted === $this->withoutGrant ? null : Usd::share($this->disbursedOfGrantCents, $this->grantCents);
    }
}
