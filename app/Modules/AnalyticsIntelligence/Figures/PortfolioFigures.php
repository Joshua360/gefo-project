<?php

namespace App\Modules\AnalyticsIntelligence\Figures;

use App\Models\User;
use App\Modules\MonitoringEvaluation\Models\ReportedDisbursement;
use App\Modules\ProjectPortfolio\Enums\AgencyRole;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Models\GefDisbursement;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Support\Usd;
use JsonException;
use UnexpectedValueException;

/**
 * Reads each project's figures for the dashboard in one query. Only the
 * projects the user may reach are read (Project::scopeVisibleTo), so a total
 * never counts a project its reader couldn't open, whoever is later given
 * the dashboard.
 */
final class PortfolioFigures
{
    /** @return list<ProjectFigures> */
    public function reachableBy(User $user, PortfolioScope $scope): array
    {
        $projects = Project::query()->visibleTo($user);

        if ($scope === PortfolioScope::Published) {
            $projects->published();
        }

        $query = $projects->toBase();

        // The agency's latest total, and the sum of GEF's payments. Amounts
        // stay in PostgreSQL's exact numeric type and arrive as strings.
        $latestReport = ReportedDisbursement::query()->toBase()
            ->select(['cumulative_usd', 'as_of'])
            ->whereColumn('reported_disbursements.project_id', 'projects.id')
            ->orderByDesc('as_of')
            ->limit(1);
        $gefPayments = GefDisbursement::query()->toBase()
            ->selectRaw('count(*) as payments, sum(amount_usd) as paid_usd')
            ->whereColumn('gef_disbursements.project_id', 'projects.id');
        $agencies = $query->newQuery()
            ->from('agency_project')
            ->selectRaw("coalesce(json_agg(agency_project.agency_id order by agency_project.agency_id), '[]'::json)")
            ->whereColumn('agency_project.project_id', 'projects.id')
            ->where('agency_project.role', AgencyRole::Implementing->value);

        $rows = $query
            ->select([
                'projects.id', 'projects.cycle_id', 'projects.visibility', 'projects.gef_focal_areas',
                'projects.gef_grant_usd', 'projects.gef_co_financing_usd', 'projects.gef_source_as_of',
                'latest_report.cumulative_usd as reported_usd', 'latest_report.as_of as reported_as_of',
                'gef_payments.payments as gef_payments', 'gef_payments.paid_usd as gef_paid_usd',
            ])
            ->selectRaw('round(projects.gef_grant_usd * projects.gef_kenya_share_percent / 100, 2) as kenya_share_usd')
            ->selectSub($agencies, 'agency_ids')
            ->leftJoinLateral($latestReport, 'latest_report')
            ->leftJoinLateral($gefPayments, 'gef_payments')
            ->orderBy('projects.id')
            ->get();

        $figures = [];

        foreach ($rows as $row) {
            $figures[] = new ProjectFigures(
                projectId: (int) $row->id,
                cycleId: $row->cycle_id === null ? null : (int) $row->cycle_id,
                isPublished: $row->visibility === ProjectVisibility::Published->value,
                focalAreas: array_map('strval', self::list($row->gef_focal_areas)),
                agencyIds: array_map('intval', self::list($row->agency_ids)),
                grantCents: self::cents($row->gef_grant_usd),
                kenyaShareCents: self::cents($row->kenya_share_usd),
                coFinancingCents: self::cents($row->gef_co_financing_usd),
                disbursed: DisbursedFigure::choose(
                    self::text($row->reported_usd),
                    self::text($row->reported_as_of),
                    (int) $row->gef_payments,
                    self::text($row->gef_paid_usd),
                    self::text($row->gef_source_as_of),
                ),
            );
        }

        return $figures;
    }

    private static function cents(mixed $amount): ?int
    {
        $text = self::text($amount);

        return $text === null ? null : Usd::cents($text);
    }

    private static function text(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    /**
     * A JSON list the database built.
     *
     * @return list<scalar>
     */
    private static function list(mixed $json): array
    {
        try {
            $list = json_decode((string) $json, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException $invalid) {
            throw new UnexpectedValueException('The database gave a list that is not JSON.', previous: $invalid);
        }

        if (! is_array($list) || ! array_is_list($list)) {
            throw new UnexpectedValueException('The database gave something other than a list.');
        }

        return array_values(array_filter($list, 'is_scalar'));
    }
}
