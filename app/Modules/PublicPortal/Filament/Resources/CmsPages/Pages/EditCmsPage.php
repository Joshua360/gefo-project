<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsPages\Pages;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsPages\CmsPageResource;
use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use App\Modules\PublicPortal\Services\Cms\CmsBody;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

final class EditCmsPage extends EditRecord
{
    use MapsDraftValidation;
    protected static string $resource = CmsPageResource::class;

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
            'body' => CmsBody::forEditor($revision->body, $revision->body_format),
            'content_blocks' => $revision->content_blocks ?? [],
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User && $record instanceof CmsPage, 403);
        try {
            $revision = app(DraftContentService::class)->revisePage($actor, $record, $this->expectedRevision, array_merge($data, ['body_format' => 'html']));
            $this->expectedRevision = $revision->revision_number;
            return $record->refresh();
        } catch (ValidationException $error) {
            throw $this->formValidation($error);
        }
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('history')->label('Preview saved revisions')
            ->url(fn (): string => route('gef.cms.pages.history', ['page' => $this->getRecord()->getKey()]))];
    }

    protected function getSavedNotificationTitle(): ?string { return 'New draft revision saved'; }
    protected function getRedirectUrl(): string { return CmsPageResource::getUrl('index'); }
}
