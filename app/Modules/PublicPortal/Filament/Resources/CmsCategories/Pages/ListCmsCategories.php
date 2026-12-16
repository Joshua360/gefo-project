<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsCategories\Pages;

use App\Modules\PublicPortal\Filament\Resources\CmsCategories\CmsCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListCmsCategories extends ListRecords
{
    protected static string $resource = CmsCategoryResource::class;

    public function getSubheading(): string
    {
        return 'Organise news articles into consistent editorial categories.';
    }
    protected function getHeaderActions(): array { return [CreateAction::make()->label('New category')]; }
}
