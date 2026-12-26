<?php

namespace App\Modules\AnalyticsIntelligence\RiskFlags\Rules;

use App\Modules\AnalyticsIntelligence\RiskFlags\RiskCheck;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskRule;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskSubject;
use App\Modules\MonitoringEvaluation\Tracking\PirYear;

/**
 * Poor PIR ratings (S7, the OFP's default until it confirms): in the latest
 * Project Implementation Report recorded, the development objective or the
 * implementation progress is rated moderately unsatisfactory or worse.
 */
final class PoorPirRatingsRule implements RiskRule
{
    public const string KEY = 'poor_pir_ratings';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'PIR ratings of MU or worse';
    }

    public function check(RiskSubject $project, string $today): RiskCheck
    {
        $pir = $project->latestPir;

        if ($pir === null) {
            return RiskCheck::cannotCheck('no PIR ratings');
        }

        $ratings = sprintf(
            '%s: development objective %s, implementation progress %s.',
            PirYear::label($pir->pir_year),
            $pir->objective_rating->label(),
            $pir->progress_rating->label(),
        );

        return $pir->objective_rating->isOfConcern() || $pir->progress_rating->isOfConcern()
            ? RiskCheck::flagged($ratings)
            : RiskCheck::clear($ratings);
    }
}
