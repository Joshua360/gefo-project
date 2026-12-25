<?php

namespace App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages;

use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectActions;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;
use Filament\Resources\Pages\ListRecords;

final class ListProjects extends ListRecords
{
    protected static string $resource = ProjectResource::class;

    public function getTitle(): string
    {
        return 'Projects';
    }

    protected function getHeaderActions(): array
    {
        return [ProjectActions::addByHand()];
    }

    public function getSubheading(): string
    {
        return 'Every project you can reach, drafts included. The public site shows only published projects. Once nothing about a draft waits in the review queue, send it for approval: an approver publishes it from Approvals.';
    }
}
