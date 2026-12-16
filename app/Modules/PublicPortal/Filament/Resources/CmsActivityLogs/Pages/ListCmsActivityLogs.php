<?php

namespace App\Modules\PublicPortal\Filament\Resources\CmsActivityLogs\Pages;

use App\Modules\PublicPortal\Filament\Resources\CmsActivityLogs\CmsActivityLogResource;
use Filament\Resources\Pages\ListRecords;

final class ListCmsActivityLogs extends ListRecords
{
    protected static string $resource = CmsActivityLogResource::class;

    public function getSubheading(): string
    {
        return 'Review the read-only audit trail of editorial changes and publication actions.';
    }

    protected function getHeaderActions(): array { return []; }
}
