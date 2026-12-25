<?php

namespace App\Modules\BusinessProcesses\Filament\Resources\Approvals\Pages;

use App\Modules\BusinessProcesses\Filament\Resources\Approvals\ApprovalResource;
use Filament\Resources\Pages\ListRecords;

final class ListApprovals extends ListRecords
{
    protected static string $resource = ApprovalResource::class;

    public function getTitle(): string
    {
        return 'Approvals';
    }

    public function getSubheading(): string
    {
        return 'What waits for an OFP approver before the public sees it, oldest first. An approver takes an item, then approves it, returns it with what should change, or rejects it. Nobody approves what they sent.';
    }
}
