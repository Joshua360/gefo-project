<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsCategories\Pages;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsCategories\CmsCategoryResource;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

final class CreateCmsCategory extends CreateRecord
{
    protected static string $resource = CmsCategoryResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User, 403);
        try {
            return app(DraftContentService::class)->createCategory($actor, $data['slug'], $data['name']);
        } catch (ValidationException $error) {
            $messages = [];
            foreach ($error->errors() as $field => $errors) {
                $messages['data.'.$field] = $errors;
            }
            throw ValidationException::withMessages($messages);
        } catch (QueryException $error) {
            if (($error->errorInfo[0] ?? null) === '23505' && str_contains($error->getMessage(), 'cms_categories_slug_unique')) {
                throw ValidationException::withMessages(['data.slug' => 'This category slug is already in use.']);
            }
            throw $error;
        }
    }

    protected function getCreatedNotificationTitle(): ?string { return 'News category created'; }
    protected function getRedirectUrl(): string { return CmsCategoryResource::getUrl('index'); }
}
