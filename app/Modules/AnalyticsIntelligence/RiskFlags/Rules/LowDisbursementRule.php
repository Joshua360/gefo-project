<?php

namespace App\Modules\AnalyticsIntelligence\RiskFlags\Rules;

use App\Modules\AnalyticsIntelligence\Figures\DisbursedFigure;
use App\Modules\AnalyticsIntelligence\Figures\DisbursementSource;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskCheck;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskRule;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskSubject;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\ProjectPortfolio\Support\Usd;
use Carbon\CarbonImmutable;
use UnexpectedValueException;

/**
 * Low disbursement at mid-term (S5, the OFP's default until it confirms):
 * past the halfway point between its start and end dates, the project has
 * disbursed less than half its GEF grant. The disbursed figure is the
 * dashboard's (S4): the agency's latest total, or else GEF's payments.
 */
final class LowDisbursementRule implements RiskRule
{
    public const string KEY = 'low_disbursement';

    /** A project past mid-term that has disbursed less than this share of its grant is flagged. */
    public const int THRESHOLD_PERCENT = 50;

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Low disbursement at mid-term';
    }

    public function check(RiskSubject $project, string $today): RiskCheck
    {
        $grant = $project->grantCents;

        if ($project->startDate === null || $project->endDate === null) {
            return RiskCheck::cannotCheck('no start or end date');
        }

        if ($project->endDate <= $project->startDate) {
            return RiskCheck::cannotCheck('an end date that isn’t after its start date');
        }

        if ($grant === null || $grant <= 0) {
            return RiskCheck::cannotCheck('no grant figure');
        }

        $start = self::date($project->startDate);
        $midpoint = $start->addDays(intdiv((int) $start->diffInDays(self::date($project->endDate)), 2))->toDateString();
        $halfway = sprintf('halfway between %s and %s is %s', TrackingInput::show($project->startDate), TrackingInput::show($project->endDate), TrackingInput::show($midpoint));

        if ($today <= $midpoint) {
            return RiskCheck::clear("Not yet past mid-term: {$halfway}.");
        }

        $disbursed = $project->disbursed;
        $share = (string) Usd::share($disbursed->cents, $grant);

        if ($disbursed->cents * 100 >= $grant * self::THRESHOLD_PERCENT) {
            return RiskCheck::clear(ucfirst(self::disbursed($disbursed)).": {$share} of the ".Usd::format($grant).' grant, past mid-term.');
        }

        return RiskCheck::flagged(sprintf(
            'Past mid-term (%s), and %s: %s of the %s grant, under %d%%.',
            $halfway,
            self::disbursed($disbursed),
            $share,
            Usd::format($grant),
            self::THRESHOLD_PERCENT,
        ));
    }

    /** Where the figure comes from, and its date. */
    private static function disbursed(DisbursedFigure $figure): string
    {
        return match ($figure->source) {
            DisbursementSource::Agency => 'the agency reports '.Usd::format($figure->cents).' disbursed by '.TrackingInput::show($figure->asOf),
            DisbursementSource::Gef => 'GEF’s payments total '.Usd::format($figure->cents).($figure->asOf === null ? '' : ' in its file of '.TrackingInput::show($figure->asOf)),
            DisbursementSource::None => 'neither the agency nor GEF’s files record any disbursement',
        };
    }

    private static function date(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC') ?: throw new UnexpectedValueException("\"{$date}\" is not a date.");
    }
}
