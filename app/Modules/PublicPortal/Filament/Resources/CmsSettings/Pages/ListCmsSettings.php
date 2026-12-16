<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsSettings\Pages;
use App\Modules\PublicPortal\Filament\Resources\CmsSettings\CmsSettingResource;
use App\Modules\PublicPortal\Models\Cms\CmsSetting;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
final class ListCmsSettings extends ListRecords
{
    protected static string $resource = CmsSettingResource::class;

    public function getSubheading(): string
    {
        return 'Manage site identity, contact details, search metadata and social links.';
    }
    protected function getHeaderActions(): array { return [CreateAction::make()->label('Configure website')->visible(fn (): bool => !CmsSetting::query()->exists())]; }
}
