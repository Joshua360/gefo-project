<?php

namespace App\Modules\PublicPortal\Filament\Resources\CmsMediaAssets\Pages;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsMediaAssets\CmsMediaAssetResource;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use App\Modules\PublicPortal\Services\Cms\BulkEditorialMediaUploader;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaLibrary;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

final class ListCmsMediaAssets extends ListRecords
{
    protected static string $resource = CmsMediaAssetResource::class;

    /** Grid is the image-first default; the URL keeps the choice on refresh/back navigation. */
    #[Url(as: 'layout')]
    public string $mediaView = 'grid';

    public function isGridView(): bool
    {
        return $this->mediaView !== 'list';
    }

    public function setMediaView(string $view): void
    {
        if (! in_array($view, ['grid', 'list'], true) || $view === $this->mediaView) {
            return;
        }

        $this->mediaView = $view;

        // Switch the in-memory table schema immediately. Reinitializing the
        // entire table would clear the editor's existing filters and page.
        $this->getTable()
            ->columns($this->isGridView()
                ? CmsMediaAssetResource::gridColumns()
                : CmsMediaAssetResource::listColumns())
            ->contentGrid($this->isGridView()
                ? CmsMediaAssetResource::GRID_BREAKPOINTS
                : null);
    }

    public function getSubheading(): string
    {
        return 'Browse images, open Details to see metadata, and move unused images to Trash.';
    }

    public function getTabs(): array
    {
        return [
            'library' => Tab::make('Library')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->inLibrary()),
            'trash' => Tab::make('Trash')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->inTrash()),
        ];
    }

    public function getDefaultActiveTab(): string | int | null
    {
        return 'library';
    }


    protected function getHeaderActions(): array
    {
        return [
            Action::make('viewGrid')
                ->label('Grid')
                ->icon('heroicon-o-squares-2x2')
                ->color(fn (): string => $this->isGridView() ? 'primary' : 'gray')
                ->extraAttributes(fn (): array => ['aria-pressed' => $this->isGridView() ? 'true' : 'false'])
                ->action(fn () => $this->setMediaView('grid')),
            Action::make('viewList')
                ->label('List')
                ->icon('heroicon-o-list-bullet')
                ->color(fn (): string => ! $this->isGridView() ? 'primary' : 'gray')
                ->extraAttributes(fn (): array => ['aria-pressed' => ! $this->isGridView() ? 'true' : 'false'])
                ->action(fn () => $this->setMediaView('list')),
            Action::make('uploadMultipleImages')
                ->label('Upload multiple images')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('primary')
                ->visible(fn (): bool => Filament::auth()->user()?->can('create', CmsMediaAsset::class) ?? false)
                ->modalHeading('Select or drag images')
                ->modalDescription('Choose up to 20 JPEG, PNG or WebP photos. Each image becomes a separate, privately stored media record. Drag files into the upload area or select them together.')
                ->modalWidth('5xl')
                ->modalSubmitActionLabel('Import images')
                ->schema([
                    FileUpload::make('images')
                        ->label('Select or drag images')
                        ->image()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                        ->mimeTypeMap(['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'])
                        ->multiple()
                        ->maxFiles(BulkEditorialMediaUploader::MAX_FILES)
                        ->automaticallyResizeImagesMode('contain')
                        ->automaticallyResizeImagesToWidth('3200')
                        ->automaticallyResizeImagesToHeight('3200')
                        ->automaticallyUpscaleImagesWhenResizing(false)
                        ->maxSize(8192)
                        ->maxParallelUploads(1)
                        ->panelLayout('grid')
                        // Receive temporary uploads through Livewire's configured disk.
                        // BulkEditorialMediaUploader stores re-encoded final files on
                        // the dedicated private media disk; no files are auto-stored.
                        ->visibility('private')
                        ->storeFiles(false)
                        ->preventFilePathTampering()
                        ->required()
                        ->helperText('Up to 20 images, maximum 8 MiB each after browser resizing. Large photographs are automatically downsized. Titles are derived from filenames. Image descriptions can be reviewed later. A missing description will warn but will not block publishing a website page.'),
                    TextInput::make('credit')
                        ->label('Shared photographer / credit (optional)')
                        ->maxLength(300)
                        ->helperText('Applied to every selected image. Leave blank for photographs with different credits.'),
                ])
                // Images are stored on disk; a transaction over the entire batch risks orphaned files.
                ->databaseTransaction(false)
                ->action(function (array $data): void {
                    $actor = Filament::auth()->user();
                    abort_unless($actor instanceof User, 403);

                    $uploader = app(BulkEditorialMediaUploader::class);
                    $result = $uploader->upload($actor, $data);
                    if ($result['uploaded'] > 0) {
                        Notification::make()
                            ->title($result['uploaded'].' image(s) imported privately')
                            ->body('Image descriptions were marked for later editorial review. Website pages can still be saved and published.')
                            ->success()
                            ->send();
                    }
                    if ($result['failed'] > 0) {
                        Notification::make()
                            ->title($result['failed'].' image(s) could not be imported')
                            ->body(implode(' | ', $uploader->failureReasons()) ?: 'Check file type, size and dimensions. Successfully imported images were kept; retry only failed images.')
                            ->warning()
                            ->send();
                    }
                }),
            CreateAction::make()->label('Upload one image'),
        ];
    }
}
