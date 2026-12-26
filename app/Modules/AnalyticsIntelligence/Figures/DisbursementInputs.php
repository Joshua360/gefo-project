<?php

namespace App\Modules\AnalyticsIntelligence\Figures;

use App\Modules\MonitoringEvaluation\Models\ReportedDisbursement;
use App\Modules\ProjectPortfolio\Models\GefDisbursement;
use Illuminate\Database\Query\Builder;

/**
 * What a project's disbursed figure (DisbursedFigure) is worked out from,
 * read in the same query as the project: the agency's latest total and the
 * sum of GEF's payments. The dashboard's totals and the risk flags both read
 * it this way, so they always agree. Amounts stay in PostgreSQL's exact
 * numeric type and arrive as strings.
 */
final class DisbursementInputs
{
    /** Adds the inputs to a query on projects, after its select(). */
    public static function join(Builder $projects): Builder
    {
        $latestReport = ReportedDisbursement::query()->toBase()
            ->select(['cumulative_usd', 'as_of'])
            ->whereColumn('reported_disbursements.project_id', 'projects.id')
            ->orderByDesc('as_of')
            ->limit(1);
        $gefPayments = GefDisbursement::query()->toBase()
            ->selectRaw('count(*) as payments, sum(amount_usd) as paid_usd')
            ->whereColumn('gef_disbursements.project_id', 'projects.id');

        return $projects
            ->addSelect([
                'latest_report.cumulative_usd as dsb_reported_usd', 'latest_report.as_of as dsb_reported_as_of',
                'gef_payments.payments as dsb_gef_payments', 'gef_payments.paid_usd as dsb_gef_paid_usd',
                'projects.gef_source_as_of as dsb_gef_as_of',
            ])
            ->leftJoinLateral($latestReport, 'latest_report')
            ->leftJoinLateral($gefPayments, 'gef_payments');
    }

    /** The figure, from a row the joined query gave. */
    public static function figure(object $row): DisbursedFigure
    {
        return DisbursedFigure::choose(
            self::text($row->dsb_reported_usd ?? null),
            self::text($row->dsb_reported_as_of ?? null),
            (int) ($row->dsb_gef_payments ?? 0),
            self::text($row->dsb_gef_paid_usd ?? null),
            self::text($row->dsb_gef_as_of ?? null),
        );
    }

    private static function text(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
