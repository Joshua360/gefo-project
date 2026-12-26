<?php

namespace App\Modules\AnalyticsIntelligence\Filament\Resources\UpdateRequests\Pages;

use App\Modules\AnalyticsIntelligence\Filament\Resources\UpdateRequests\UpdateRequestResource;
use Filament\Resources\Pages\ListRecords;

final class ListUpdateRequests extends ListRecords
{
    protected static string $resource = UpdateRequestResource::class;

    public function getSubheading(): string
    {
        return 'Approvers ask the agency staff who reach a flagged project for an update by a due date. Mark a request done once the project’s data is up to date, saying what you updated; the approver who asked hears back.';
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
