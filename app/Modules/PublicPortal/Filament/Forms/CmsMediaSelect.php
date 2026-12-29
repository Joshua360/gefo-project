<?php
namespace App\Modules\PublicPortal\Filament\Forms;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsMediaAssets\CmsMediaAssetResource;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use App\Modules\PublicPortal\Services\Cms\AvailableMediaAsset;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaLibrary;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaMetadata;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;

/**
 * Selects a stable media ID within a page, article, or banner editor.
 * The dropdown itself previews private thumbnails; an inline create action
 * uploads and automatically selects an image without leaving the draft.
 */
final class CmsMediaSelect
{
    public static function make(string $field = 'media_asset_id', string $label = 'Media library photograph'): Select
    {
        return Select::make($field)
            ->label($label)
            ->placeholder('Browse existing images or upload one')
            ->nullable()
            ->searchable()
            ->preload()
            ->allowHtml()
            ->options(fn (): array => self::libraryOptions())
            ->getSearchResultsUsing(fn (string $search): array => self::libraryOptions($search))
            ->getOptionLabelUsing(function ($value): ?string {
                $asset = CmsMediaAsset::query()->inLibrary()->with('latestMetadata')->find($value);
                return $asset && (string) $asset->getKey() === (string) $value
                    ? self::thumbnailLabel($asset)
                    : null;
            })
            ->rule(new AvailableMediaAsset())
            ->createOptionForm([
                FileUpload::make('image')->label('Choose image from computer')
                    ->required()->image()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->mimeTypeMap(['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'])
                    ->automaticallyResizeImagesMode('contain')
                    ->automaticallyResizeImagesToWidth('3200')
                    ->automaticallyResizeImagesToHeight('3200')
                    ->automaticallyUpscaleImagesWhenResizing(false)
                    ->maxSize(8192)
                    ->visibility('private')
                    ->storeFiles(false)
                    ->preventFilePathTampering()
                    ->helperText('Large photos resize automatically. Title and alt text can be added later in Media Library.'),
            ])
            ->createOptionUsing(function (array $data): int {
                $actor = Filament::auth()->user();
                abort_unless($actor instanceof User, 403);
                return (int) app(EditorialMediaLibrary::class)->upload($actor, $data)->getKey();
            })
            ->createOptionAction(fn (Action $action): Action => $action
                ->label('Upload image')
                ->modalHeading('Upload and select a new image')
                ->modalSubmitActionLabel('Upload and use image')
                ->modalWidth('2xl')
                ->visible(fn (): bool => Filament::auth()->user()?->can('create', CmsMediaAsset::class) ?? false))
            ->hintAction(Action::make('manageMediaLibrary')
                ->label('Manage image library')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->url(fn (): string => CmsMediaAssetResource::getUrl('index', panel: 'admin'))
                ->openUrlInNewTab()
                ->visible(fn (): bool => CmsMediaAssetResource::canAccess()))
            ->helperText('Choose a thumbnail or use + to upload and select an image. Missing descriptions are flagged for later review, not blocked from page Save.');
    }

    /** @return array<string,string> */
    public static function libraryOptions(string $search = ''): array
    {
        return CmsMediaAsset::query()->inLibrary()
            ->when(trim($search) !== '', fn ($query) => $query->where(function ($q) use ($search): void {
                $q->where('title', 'ilike', '%'.$search.'%')
                    ->orWhereHas('metadataRevisions', fn ($revisions) => $revisions->where('title', 'ilike', '%'.$search.'%'));
            }))
            ->with('latestMetadata')->orderByDesc('id')->limit(48)
            ->get()->mapWithKeys(fn (CmsMediaAsset $asset): array => [
                (string) $asset->getKey() => self::thumbnailLabel($asset),
            ])->all();
    }

    private static function thumbnailLabel(CmsMediaAsset $asset): string
    {
        $title = app(EditorialMediaMetadata::class)->current($asset)['title'];
        $url = route('gef.cms.media.preview', ['asset' => $asset->getKey()]);
        // All dynamic values are escaped: allowHtml is only for our trusted
        // image markup, never for the editor-supplied title or URL.
        return '<span style="display:inline-flex;align-items:center;gap:0.6rem">'
            .'<img src="'.e($url).'" alt="" loading="lazy" style="width:64px;height:46px;object-fit:cover;border-radius:0.35rem" />'
            .'<span>'.e($title).' (#'.(int) $asset->getKey().')</span></span>';
    }
}
