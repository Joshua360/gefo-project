<?php

namespace App\Modules\BusinessProcesses\Filament\Resources\Approvals\Pages;

use App\Modules\BusinessProcesses\Filament\Resources\Approvals\ApprovalActions;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\ApprovalResource;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use Filament\Resources\Pages\ViewRecord;

final class ViewApproval extends ViewRecord
{
    protected static string $resource = ApprovalResource::class;

    public function getTitle(): string
    {
        $item = $this->getRecord();

        return $item instanceof ApprovalItem ? "Item #{$item->id}" : 'Item';
    }

    protected function getHeaderActions(): array
    {
        return ApprovalActions::all();
    }
}
