<?php

namespace App\Modules\AnalyticsIntelligence\Figures;

use App\Modules\ProjectPortfolio\Support\Usd;

/**
 * How much of a project's GEF grant has been disbursed, by the rule agreed
 * for step 10 (S4): the agency's latest reported total, which is the more
 * recent and covers what GEF's files lag behind on; if there is none, the
 * sum of GEF's payments; otherwise nothing, counted as zero. Risk flags
 * (10c) use the same rule, so the dashboard and the flags agree.
 */
final readonly class DisbursedFigure
{
    /**
     * @param  int  $cents  the figure, in cents; zero when there is none
     * @param  string|null  $asOf  the date it is as of ("2026-09-30"): the agency's date, or the date of GEF's file
     */
    private function __construct(
        public int $cents,
        public DisbursementSource $source,
        public ?string $asOf,
    ) {}

    /**
     * From the amounts as the database gives them ("2577591.00").
     *
     * @param  string|null  $reportedUsd  the agency's latest total, if any
     * @param  string|null  $reportedAsOf  its date
     * @param  int  $gefPayments  how many payments GEF's files list
     * @param  string|null  $gefPaidUsd  their sum
     * @param  string|null  $gefAsOf  the date of GEF's file
     */
    public static function choose(
        ?string $reportedUsd,
        ?string $reportedAsOf,
        int $gefPayments,
        ?string $gefPaidUsd,
        ?string $gefAsOf,
    ): self {
        if ($reportedUsd !== null) {
            return new self(Usd::cents($reportedUsd), DisbursementSource::Agency, $reportedAsOf);
        }

        if ($gefPayments > 0 && $gefPaidUsd !== null) {
            return new self(Usd::cents($gefPaidUsd), DisbursementSource::Gef, $gefAsOf);
        }

        return new self(0, DisbursementSource::None, null);
    }
}
