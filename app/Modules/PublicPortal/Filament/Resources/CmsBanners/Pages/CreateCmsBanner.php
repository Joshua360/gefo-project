<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsBanners\Pages;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsBanners\CmsBannerResource;
use App\Modules\PublicPortal\Services\Cms\BannerDraftService;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

final class CreateCmsBanner extends CreateRecord
{
    use MapsBannerValidation;
    protected static string $resource = CmsBannerResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User, 403);
        try {
            return app(BannerDraftService::class)->create($actor, $data['slug'], $data);
        } catch (ValidationException $error) {
            throw $this->formValidation($error);
        } catch (QueryException $error) {
            // The unique constraint is the final guard against concurrent duplicate slugs.
            if (($error->errorInfo[0] ?? null) === '23505' && str_contains($error->getMessage(), 'cms_banners_slug_unique')) {
                throw ValidationException::withMessages(['data.slug' => 'This banner slug is already in use.']);
            }
            throw $error;
        }
    }

    protected function getCreatedNotificationTitle(): ?string { return 'Draft banner created'; }
    protected function getRedirectUrl(): string { return CmsBannerResource::getUrl('index'); }
}
