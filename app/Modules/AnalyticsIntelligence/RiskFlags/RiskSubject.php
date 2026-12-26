<?php

namespace App\Modules\AnalyticsIntelligence\RiskFlags;

use App\Modules\AnalyticsIntelligence\Figures\DisbursedFigure;
use App\Modules\MonitoringEvaluation\Models\Milestone;
use App\Modules\MonitoringEvaluation\Models\PirRating;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;

/** What the risk rules read about one project. Dates are "2026-12-26"; amounts are in cents. */
final readonly class RiskSubject
{
    /**
     * @param  list<Milestone>  $milestones  every milestone, whatever its status, by planned date
     * @param  PirRating|null  $latestPir  the ratings for the latest PIR year recorded
     */
    public function __construct(
        public int $projectId,
        public string $gefProjectId,
        public ?ProjectStage $stage,
        public ?string $startDate,
        public ?string $endDate,
        public ?int $grantCents,
        public DisbursedFigure $disbursed,
        public array $milestones,
        public ?PirRating $latestPir,
    ) {}
}
