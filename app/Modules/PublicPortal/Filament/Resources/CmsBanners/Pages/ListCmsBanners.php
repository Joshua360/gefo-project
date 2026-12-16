<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsBanners\Pages;

use App\Modules\PublicPortal\Filament\Resources\CmsBanners\CmsBannerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListCmsBanners extends ListRecords
{
    protected static string $resource = CmsBannerResource::class;

    public function getSubheading(): string
    {
        return 'Manage homepage banners, display order and publication revisions.';
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New banner')];
    }
}
