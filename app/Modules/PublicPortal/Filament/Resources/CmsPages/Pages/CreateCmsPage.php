<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsPages\Pages;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsPages\CmsPageResource;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

final class CreateCmsPage extends CreateRecord
{
    use MapsDraftValidation;
    protected static string $resource = CmsPageResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User, 403);
        try {
            return app(DraftContentService::class)->createPage($actor, $data['slug'], array_merge($data, ['body_format' => 'html']));
        } catch (ValidationException $error) {
            throw $this->formValidation($error);
        } catch (QueryException $error) {
            // The unique constraint is the final guard against concurrent duplicate slugs.
            if (($error->errorInfo[0] ?? null) === '23505' && str_contains($error->getMessage(), 'cms_pages_slug_unique')) {
                throw ValidationException::withMessages(['data.slug' => 'This page slug is already in use.']);
            }
            throw $error;
        }
    }

    protected function getCreatedNotificationTitle(): ?string { return 'Draft page created'; }
    protected function getRedirectUrl(): string
    {
        return CmsPageResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
