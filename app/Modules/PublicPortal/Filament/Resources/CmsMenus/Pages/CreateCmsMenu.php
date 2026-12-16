<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsMenus\Pages;
use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsMenus\CmsMenuResource;
use App\Modules\PublicPortal\Services\Cms\SiteConfigurationDraftService;
use App\Modules\PublicPortal\Filament\Forms\MapsConfigurationValidation;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
final class CreateCmsMenu extends CreateRecord
{
    use MapsConfigurationValidation;
    protected static string $resource = CmsMenuResource::class;
    protected function handleRecordCreation(array $data): Model
    {
        $actor=Filament::auth()->user(); abort_unless($actor instanceof User,403);
        try { return app(SiteConfigurationDraftService::class)->createMenu($actor,$data['location'],$data); }
        catch (ValidationException $error) { throw $this->configurationValidation($error,'location'); }
        catch (QueryException $error) {
            if (($error->errorInfo[0] ?? null)==='23505' && str_contains($error->getMessage(),'cms_menus_location_unique')) throw ValidationException::withMessages(['data.location'=>'This configuration already exists. Edit the existing record.']);
            throw $error;
        }
    }
    protected function getCreatedNotificationTitle(): ?string { return 'Configuration draft created'; }
    protected function getRedirectUrl(): string { return CmsMenuResource::getUrl('index'); }
}
