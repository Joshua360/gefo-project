<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsMediaAssets\Pages;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsMediaAssets\CmsMediaAssetResource;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaLibrary;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class CreateCmsMediaAsset extends CreateRecord
{
    protected static string $resource = CmsMediaAssetResource::class;
    // A file write is not a database transaction. Avoid an outer Filament transaction;
    // the service cleans up a failed insert itself.
    protected ?bool $hasDatabaseTransactions = false;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User,403);
        try {
            return app(EditorialMediaLibrary::class)->upload($actor,$data);
        } catch (ValidationException $error) {
            $messages = [];
            foreach ($error->errors() as $key=>$value) $messages['data.'.$key] = $value;
            throw ValidationException::withMessages($messages);
        }
    }

    protected function getCreatedNotificationTitle(): ?string { return 'Image stored privately'; }
    protected function getRedirectUrl(): string { return CmsMediaAssetResource::getUrl('index'); }
}
