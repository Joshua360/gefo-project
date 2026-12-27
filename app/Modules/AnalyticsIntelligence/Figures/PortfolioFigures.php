<?php

namespace App\Modules\AnalyticsIntelligence\Figures;

use App\Models\User;
use App\Modules\ProjectPortfolio\Enums\AgencyRole;
use App\Modules\ProjectPortfolio\Enums\GefProjectType;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Support\KenyasPart;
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
        $agencies = $query->newQuery()
            ->from('agency_project')
            ->selectRaw("coalesce(json_agg(agency_project.agency_id order by agency_project.agency_id), '[]'::json)")
            ->whereColumn('agency_project.project_id', 'projects.id')
            ->where('agency_project.role', AgencyRole::Implementing->value);

        $query->select([
            'projects.id', 'projects.cycle_id', 'projects.visibility', 'projects.gef_focal_areas',
            'projects.gef_grant_usd', 'projects.gef_co_financing_usd',
            'projects.gef_scope', 'projects.gef_project_type', 'projects.gef_kenya_share_percent',
        ])
            ->selectSub($agencies, 'agency_ids');

        $rows = DisbursementInputs::join($query)->orderBy('projects.id')->get();

        $figures = [];

        foreach ($rows as $row) {
            $figures[] = new ProjectFigures(
                projectId: (int) $row->id,
                cycleId: $row->cycle_id === null ? null : (int) $row->cycle_id,
                isPublished: $row->visibility === ProjectVisibility::Published->value,
                focalAreas: array_map('strval', self::list($row->gef_focal_areas)),
                agencyIds: array_map('intval', self::list($row->agency_ids)),
                grantCents: self::cents($row->gef_grant_usd),
                coFinancingCents: self::cents($row->gef_co_financing_usd),
                disbursed: DisbursementInputs::figure($row),
                kenyasPart: KenyasPart::of(
                    $row->gef_scope === null ? null : ProjectScope::from((string) $row->gef_scope),
                    $row->gef_project_type === null ? null : GefProjectType::from((string) $row->gef_project_type),
                    $row->gef_kenya_share_percent === null ? null : (string) $row->gef_kenya_share_percent,
                ),
            );
        }

        return $figures;
    }

    private static function cents(mixed $amount): ?int
    {
        return $amount === null ? null : Usd::cents((string) $amount);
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
