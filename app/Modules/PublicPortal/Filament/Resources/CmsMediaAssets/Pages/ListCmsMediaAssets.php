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

final class ListCmsMediaAssets extends ListRecords
{
    protected static string $resource = CmsMediaAssetResource::class;

    public function getSubheading(): string
    {
        return 'Manage private editorial images and review their metadata.';
    }

    protected function getHeaderActions(): array
    {
        return [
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
                        ->helperText('Up to 20 images, maximum 8 MiB each. Titles are derived from filenames. Each alternative description will be marked for review before public use.'),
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
                            ->body('Descriptions were provisionally populated from filenames and require editorial review before public use.')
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
