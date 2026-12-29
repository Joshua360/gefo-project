<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsArticles\Pages;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsArticles\CmsArticleResource;
use App\Modules\PublicPortal\Models\Cms\CmsArticle;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use App\Modules\PublicPortal\Services\Cms\CmsBody;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

final class EditCmsArticle extends EditRecord
{
    use MapsDraftValidation;
    protected static string $resource = CmsArticleResource::class;

    #[Locked]
    public int $expectedRevision = 0;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $page = $this->getRecord();
        $revision = $page->revisions()->orderByDesc('revision_number')->firstOrFail();
        $this->expectedRevision = $revision->revision_number;
        return [
            'slug' => $page->slug,
            'title' => $revision->title,
            'summary' => $revision->summary,
            'category_id' => $revision->category_id,
            'media_asset_id' => $revision->media_asset_id,
            'body' => CmsBody::forEditor($revision->body, $revision->body_format),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User && $record instanceof CmsArticle, 403);
        try {
            $revision = app(DraftContentService::class)->reviseArticle($actor, $record, $this->expectedRevision, array_merge($data, ['body_format' => 'html']));
            $this->expectedRevision = $revision->revision_number;
            return $record->refresh();
        } catch (ValidationException $error) {
            throw $this->formValidation($error);
        }
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('history')->label('Preview saved revisions')
            ->url(fn (): string => route('gef.cms.articles.history', ['article' => $this->getRecord()->getKey()]))];
    }

    protected function getSavedNotificationTitle(): ?string { return 'New draft revision saved'; }
    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Save draft');
    }

    protected function getRedirectUrl(): string { return CmsArticleResource::getUrl('edit', ['record' => $this->getRecord()]); }
}
