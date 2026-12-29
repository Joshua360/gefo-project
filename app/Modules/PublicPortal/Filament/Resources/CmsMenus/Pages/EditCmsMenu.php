<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsMenus\Pages;
use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsMenus\CmsMenuResource;
use App\Modules\PublicPortal\Models\Cms\CmsMenu;
use App\Modules\PublicPortal\Services\Cms\SiteConfigurationDraftService;
use App\Modules\PublicPortal\Filament\Forms\MapsConfigurationValidation;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
final class EditCmsMenu extends EditRecord
{
    use MapsConfigurationValidation;
    protected static string $resource = CmsMenuResource::class;
    #[Locked]
    public int $expectedRevision=0;
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record=$this->getRecord(); $revision=$record->revisions()->orderByDesc('revision_number')->firstOrFail();
        $this->expectedRevision=$revision->revision_number;
        return array_merge(['location'=>$record->location],$revision->content);
    }
    protected function handleRecordUpdate(Model $record,array $data): Model
    {
        $actor=Filament::auth()->user(); abort_unless($actor instanceof User && $record instanceof CmsMenu,403);
        try {
            $revision=app(SiteConfigurationDraftService::class)->revise($actor,$record,$this->expectedRevision,$data);
            $this->expectedRevision=$revision->revision_number; return $record->refresh();
        } catch (ValidationException $error) { throw $this->configurationValidation($error,'items'); }
    }
    protected function getHeaderActions(): array { return [Action::make('history')->label('Preview saved revisions')->url(fn (): string => route('gef.cms.menus.history',['menu'=>$this->getRecord()->getKey()]))]; }
    protected function getSavedNotificationTitle(): ?string { return 'Configuration draft revision saved'; }
    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Save draft');
    }

    protected function getRedirectUrl(): string { return CmsMenuResource::getUrl('edit', ['record' => $this->getRecord()]); }
}
