<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsPages\Pages;

use App\Modules\PublicPortal\Filament\Resources\CmsPages\CmsPageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListCmsPages extends ListRecords
{
    protected static string $resource = CmsPageResource::class;

    public function getSubheading(): string
    {
        return 'Edit pages and click Save to publish immediately when you have CMS publisher access. Drafts and revisions remain available.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New website page')];
    }
}
