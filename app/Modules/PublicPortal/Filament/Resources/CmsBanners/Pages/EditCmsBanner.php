<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsBanners\Pages;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsBanners\CmsBannerResource;
use App\Modules\PublicPortal\Models\Cms\CmsBanner;
use App\Modules\PublicPortal\Services\Cms\BannerDraftService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

final class EditCmsBanner extends EditRecord
{
    use MapsBannerValidation;
    protected static string $resource = CmsBannerResource::class;
    #[Locked]
    public int $expectedRevision = 0;
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $banner = $this->getRecord();
        $revision = $banner->revisions()->orderByDesc('revision_number')->firstOrFail();
        $this->expectedRevision = $revision->revision_number;
        return array_merge(['slug'=>$banner->slug], $revision->only(['title','summary','image_key','media_asset_id','image_alt','cta_label','cta_target','sort_order','enabled']));
    }
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User && $record instanceof CmsBanner, 403);
        try {
            $revision = app(BannerDraftService::class)->revise($actor,$record,$this->expectedRevision,$data);
            $this->expectedRevision = $revision->revision_number;
            return $record->refresh();
        } catch (ValidationException $error) {
            throw $this->formValidation($error);
        }
    }
    protected function getHeaderActions(): array
    {
        return [Action::make('history')->label('Preview saved revisions')->url(fn (): string => route('gef.cms.banners.history', ['banner'=>$this->getRecord()->getKey()]))];
    }
    protected function getSavedNotificationTitle(): ?string { return 'Banner draft revision saved'; }
    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Save draft');
    }

    protected function getRedirectUrl(): string { return CmsBannerResource::getUrl('edit', ['record' => $this->getRecord()]); }
}
