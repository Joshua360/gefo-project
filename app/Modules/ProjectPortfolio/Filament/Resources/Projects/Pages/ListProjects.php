<?php

namespace App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages;

use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;
use Filament\Resources\Pages\ListRecords;

final class ListProjects extends ListRecords
{
    protected static string $resource = ProjectResource::class;

    public function getTitle(): string
    {
        return 'Projects';
    }

    public function getSubheading(): string
    {
        return 'Every project you can reach, drafts included. The public site shows only published projects. An approver publishes a project once nothing about it waits in the review queue.';
    }
}
