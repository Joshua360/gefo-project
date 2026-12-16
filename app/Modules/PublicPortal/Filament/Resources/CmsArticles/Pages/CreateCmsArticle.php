<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsArticles\Pages;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsArticles\CmsArticleResource;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

final class CreateCmsArticle extends CreateRecord
{
    use MapsDraftValidation;
    protected static string $resource = CmsArticleResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User, 403);
        try {
            return app(DraftContentService::class)->createArticle($actor, $data['slug'], array_merge($data, ['body_format' => 'html']));
        } catch (ValidationException $error) {
            throw $this->formValidation($error);
        } catch (QueryException $error) {
            // The unique constraint is the final guard against concurrent duplicate slugs.
            if (($error->errorInfo[0] ?? null) === '23505' && str_contains($error->getMessage(), 'cms_articles_slug_unique')) {
                throw ValidationException::withMessages(['data.slug' => 'This article slug is already in use.']);
            }
            throw $error;
        }
    }

    protected function getCreatedNotificationTitle(): ?string { return 'Draft article created'; }
    protected function getRedirectUrl(): string { return CmsArticleResource::getUrl('index'); }
}
