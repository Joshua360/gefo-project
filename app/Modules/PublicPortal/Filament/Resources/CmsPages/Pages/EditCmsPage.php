<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsPages\Pages;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsPages\CmsPageResource;
use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use App\Modules\PublicPortal\Services\Cms\CmsBody;
use App\Modules\PublicPortal\Services\Cms\HomePageTemplate;
use App\Modules\PublicPortal\Services\Cms\PortalPageTemplates;
use App\Modules\PublicPortal\Services\Cms\LocalPublicationService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Gate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

final class EditCmsPage extends EditRecord
{
    use MapsDraftValidation;
    protected static string $resource = CmsPageResource::class;

    #[Locked]
    public int $expectedRevision = 0;

    #[Locked]
    public int $expectedPublishedPointer = 0;

    #[Locked]
    public bool $savingDraftOnly = false;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $page = $this->getRecord();
        $revision = $page->revisions()->orderByDesc('revision_number')->firstOrFail();
        $this->expectedRevision = $revision->revision_number;
        $this->expectedPublishedPointer = (int) ($page->published_revision_id ?? 0);
        return [
            'slug' => $page->slug,
            'title' => $revision->title,
            'summary' => $revision->summary,
            'body' => CmsBody::forEditor($revision->body, $revision->body_format),
            'template_key' => $page->slug === 'home' ? HomePageTemplate::KEY : (PortalPageTemplates::keyFor($page->slug) ?? 'standard'),
            'content_blocks' => $page->slug === 'home' && ($revision->template_key ?? 'standard') !== HomePageTemplate::KEY
                ? HomePageTemplate::forEditor($revision->content_blocks ?? [])
                : (PortalPageTemplates::keyFor($page->slug) !== null && ($revision->template_key ?? 'standard') !== PortalPageTemplates::keyFor($page->slug)
                    ? PortalPageTemplates::forEditor($page->slug, $revision->content_blocks ?? [])
                    : ($revision->content_blocks ?? [])),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User && $record instanceof CmsPage, 403);
        try {
            $content = array_merge($data, ['body_format' => 'html']);
            if (!$this->savingDraftOnly && Gate::forUser($actor)->allows('gef-cms-publish')) {
                $revision = app(LocalPublicationService::class)->savePageAndPublish(
                    $actor, $record, $this->expectedRevision, $this->expectedPublishedPointer, $content,
                );
                $this->expectedPublishedPointer = (int) $revision->getKey();
            } else {
                $revision = app(DraftContentService::class)->revisePage($actor, $record, $this->expectedRevision, $content);
            }
            $this->expectedRevision = $revision->revision_number;
            return $record->refresh();
        } catch (ValidationException $error) {
            throw $this->formValidation($error);
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('history')->label('Review & history')
                ->url(fn (): string => route('gef.cms.pages.history', ['page' => $this->getRecord()->getKey()])),
            Action::make('homepagePreview')->label('Full-page draft preview')
                ->url(fn (): string => route('gef.cms.pages.full-preview', ['page' => $this->getRecord()->getKey()]))
                ->openUrlInNewTab(),
            Action::make('published')->label('Open published page')
                ->url(fn (): string => app(\App\Modules\PublicPortal\Services\Cms\PublishedPortalContent::class)
                    ->pageUrl($this->getRecord()->slug))
                ->openUrlInNewTab()
                ->visible(fn (): bool => $this->getRecord()->published_revision_id !== null
                    && $this->getRecord()->published_at !== null
                    && $this->getRecord()->published_at->lte(now())),
        ];
    }

    private function canPublishOnSave(): bool
    {
        $actor = Filament::auth()->user();
        return $actor instanceof User && Gate::forUser($actor)->allows('gef-cms-publish');
    }

    public function getSubheading(): ?string
    {
        return $this->canPublishOnSave()
            ? 'Click Save to publish immediately. Use Save as draft for unfinished edits; all revisions remain in history.'
            : 'Your changes will be saved as a private draft for an authorized CMS publisher.';
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return $this->canPublishOnSave() && !$this->savingDraftOnly
            ? 'Page saved and published to the portal' : 'Draft revision saved';
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label($this->canPublishOnSave() ? 'Save' : 'Save draft');
    }

    /** A separate optional draft action does not change the one-click live Save. */
    public function saveAsDraft(): void
    {
        $this->savingDraftOnly = true;
        try {
            $this->save();
        } finally {
            $this->savingDraftOnly = false;
        }
    }

    protected function getFormActions(): array
    {
        return [
            ...parent::getFormActions(),
            ...($this->canPublishOnSave() ? [
                Action::make('saveAsDraft')->label('Save as draft')
                    ->color('gray')->action('saveAsDraft'),
            ] : []),
        ];
    }

    protected function getRedirectUrl(): string { return CmsPageResource::getUrl('edit', ['record' => $this->getRecord()]); }
}
