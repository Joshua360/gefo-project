<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsMenus\Pages;
use App\Modules\PublicPortal\Filament\Resources\CmsMenus\CmsMenuResource;
use App\Modules\PublicPortal\Models\Cms\CmsMenu;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
final class ListCmsMenus extends ListRecords
{
    protected static string $resource = CmsMenuResource::class;

    public function getSubheading(): string
    {
        return 'Manage public navigation links and their display order.';
    }
    protected function getHeaderActions(): array { return [CreateAction::make()->label('New menu')->visible(fn (): bool => CmsMenu::query()->count() < 2)]; }
}
