<?php

namespace App\Modules\ProjectPortfolio\Filament\Resources\Projects;

use App\Modules\BusinessProcesses\Filament\Proposals\ProposalForm;
use App\Modules\ProjectPortfolio\Enums\FocalArea;
use App\Modules\ProjectPortfolio\FocalAreas\FocalAreaList;
use App\Modules\ProjectPortfolio\FocalAreas\FocalAreasApproval;
use App\Modules\ProjectPortfolio\Models\Project;
use Filament\Forms\Components\CheckboxList;

/**
 * The focal areas field (step 10a): in the review queue's Confirm, in the
 * form for a project added by hand, on the project's page, and for sending
 * a returned change again. GEF's sectors are shown as a guide only: they
 * don't map to focal areas reliably. The form's rule is a convenience:
 * FocalAreaList checks every value again.
 */
final class FocalAreasForm implements ProposalForm
{
    public const string FIELD = FocalAreasApproval::FIELD;

    public function kind(): string
    {
        return FocalAreasApproval::KEY;
    }

    public function components(Project $project): array
    {
        return [self::field($project)];
    }

    /** The field, with GEF's sectors for the project as a guide when there are any. */
    public static function field(?Project $project = null): CheckboxList
    {
        return CheckboxList::make(self::FIELD)
            ->label('Focal areas')
            ->options(FocalArea::options())
            ->columns(2)
            ->required()
            ->helperText(self::guide($project));
    }

    public static function guide(?Project $project): string
    {
        if ($project?->gef_database_focal_areas !== null) {
            return 'GEF’s project database lists '.FocalAreaList::describe($project->gef_database_focal_areas).'.';
        }

        $sectors = array_filter($project->gef_sectors ?? [], is_string(...));

        return 'As GEF’s page for the project lists them.'
            .($sectors === [] ? '' : ' GEF’s sectors, as a guide only: '.implode('; ', $sectors).'.');
    }

    /** The proposal's focal areas, or the project's for a new change. */
    public function fill(Project $project, array $proposal): array
    {
        $proposed = $proposal[self::FIELD] ?? null;

        return [self::FIELD => is_array($proposed) ? $proposed : ($project->gef_focal_areas ?? [])];
    }

    public function proposal(array $data): array
    {
        return [self::FIELD => $data[self::FIELD] ?? []];
    }
}
