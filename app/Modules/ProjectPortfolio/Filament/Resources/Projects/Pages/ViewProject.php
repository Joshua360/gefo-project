<?php

namespace App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages;

use App\Modules\AnalyticsIntelligence\Filament\StarUseAction;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectActions;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;
use App\Modules\ProjectPortfolio\Models\Project;
use Filament\Resources\Pages\ViewRecord;

final class ViewProject extends ViewRecord
{
    protected static string $resource = ProjectResource::class;

    public function getTitle(): string
    {
        $project = $this->getRecord();

        return $project instanceof Project ? 'GEF '.$project->gef_project_id : 'Project';
    }

    protected function getHeaderActions(): array
    {
        return [
            ProjectActions::sendForApproval(),
            ProjectActions::openApproval(),
            ProjectActions::proposeCorrection(),
            ProjectActions::openCorrection(),
            ProjectActions::setFocalAreas(),
            ProjectActions::openFocalAreas(),
            StarUseAction::make(),
            ProjectActions::unpublish(),
        ];
    }
}
