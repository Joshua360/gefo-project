<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsMediaAssets;

use App\Modules\PublicPortal\Filament\Resources\CmsMediaAssets\Pages\CreateCmsMediaAsset;
use App\Modules\PublicPortal\Filament\Resources\CmsMediaAssets\Pages\ListCmsMediaAssets;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaMetadata;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaTrash;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Filament\Support\Enums\FontWeight;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

final class CmsMediaAssetResource extends Resource
{
    protected static ?string $model = CmsMediaAsset::class;
    protected static ?string $slug = 'media';
    protected static ?string $modelLabel = 'media image';
    protected static ?string $pluralModelLabel = 'media images';
    protected static ?string $navigationLabel = 'Media library';
    protected static string | \UnitEnum | null $navigationGroup = 'Content management';
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-photo';
    protected static ?int $navigationSort = 40;

    /** Responsive columns for thumbnail browsing; table mode retains its full detail columns. */
    public const GRID_BREAKPOINTS = ['sm' => 2, 'lg' => 3, '2xl' => 4];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            FileUpload::make('image')->label('Choose an image')->required()
                // This field receives a Livewire TEMPORARY file only. The service alone
                // writes the re-encoded image to the permanent private media disk.
                // Do not set ->disk(EditorialMediaLibrary::DISK) on this field.
                ->image()
                ->visibility('private')->preventFilePathTampering()
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                ->mimeTypeMap(['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'])
                ->automaticallyResizeImagesMode('contain')
                ->automaticallyResizeImagesToWidth('3200')
                ->automaticallyResizeImagesToHeight('3200')
                ->automaticallyUpscaleImagesWhenResizing(false)
                ->maxSize(8192)->storeFiles(false)->columnSpanFull()
                ->helperText('Upload now; title, alternative text and photo credit can be completed later under Edit details. JPEG, PNG or WebP, up to 8 MiB. Large photos are automatically resized before upload.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        $livewire = $table->getLivewire();
        $isGrid = $livewire instanceof ListCmsMediaAssets && $livewire->isGridView();

        return $table
            ->columns($isGrid ? static::gridColumns() : static::listColumns())
            ->contentGrid($isGrid ? static::GRID_BREAKPOINTS : null)
            ->filters([
            SelectFilter::make('mime_type')->label('Format')->options(['image/jpeg'=>'JPEG','image/png'=>'PNG','image/webp'=>'WebP']),
            Filter::make('needs_review')->label('Needs description review')
                ->query(fn (Builder $query): Builder => $query->where(function (Builder $assets): void {
                    $assets->where(function (Builder $unreviewed): void {
                        $unreviewed->where('alt_text', 'ilike', '[REVIEW REQUIRED]%')
                            ->whereDoesntHave('metadataRevisions');
                    })->orWhereHas('latestMetadata', fn (Builder $rev): Builder => $rev->where('alt_text', 'ilike', '[REVIEW REQUIRED]%'));
                })),
        ])->recordActions([
            Action::make('details')->label('Details')->icon('heroicon-o-information-circle')
                ->modalHeading(fn (CmsMediaAsset $record): string => app(EditorialMediaMetadata::class)->current($record)['title'])
                ->modalWidth('3xl')
                ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                ->modalContent(fn (CmsMediaAsset $record) => view('gef-cms::media-details', [
                    'asset' => $record, 'details' => app(EditorialMediaMetadata::class)->current($record),
                ])),
            ActionGroup::make([
                Action::make('preview')->label('Open image')->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (CmsMediaAsset $record): string => route('gef.cms.media.preview', ['asset' => $record->getKey()]))
                    ->openUrlInNewTab(),
                Action::make('reviewMetadata')->label('Edit details')->icon('heroicon-o-pencil-square')
                    ->visible(fn (CmsMediaAsset $record): bool => ! $record->isTrashed()
                        && (Filament::auth()->user()?->can('update', $record) ?? false))
                    ->modalHeading('Review image details')
                    ->modalDescription('Corrections are recorded as immutable metadata revisions. The original uploaded image is never replaced.')
                    ->schema([
                        Hidden::make('expected_revision'),
                        TextInput::make('title')->required()->maxLength(200),
                        Textarea::make('alt_text')->label('Accessible alternative description')->rows(3)->required()->maxLength(300)
                            ->helperText('Describe the actual image for someone who cannot see it. Remove [REVIEW REQUIRED] text.'),
                        TextInput::make('credit')->label('Photographer / credit')->maxLength(300),
                    ])
                    ->fillForm(fn (CmsMediaAsset $record): array => app(EditorialMediaMetadata::class)->current($record))
                    ->action(function (CmsMediaAsset $record, array $data): void {
                        $actor = Filament::auth()->user();
                        abort_unless($actor instanceof User, 403);
                        app(EditorialMediaMetadata::class)->revise($actor, $record, (int) ($data['expected_revision'] ?? -1), $data);
                        Notification::make()->title('Image details reviewed and versioned')->success()->send();
                    }),
                Action::make('metadataHistory')->label('Details history')->icon('heroicon-o-clock')
                    ->modalHeading('Image metadata history')
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (CmsMediaAsset $record) => view('gef-cms::media-metadata-history', [
                        'asset' => $record,
                        'revisions' => $record->metadataRevisions()->with('creator')->orderByDesc('revision_number')->limit(50)->get(),
                    ])),
                Action::make('trashImage')->label('Delete image')->icon('heroicon-o-trash')->color('danger')
                    ->visible(fn (CmsMediaAsset $record): bool => ! $record->isTrashed()
                        && (Filament::auth()->user()?->can('delete', $record) ?? false))
                    ->requiresConfirmation()
                    ->modalHeading('Move this image to Trash?')
                    ->modalDescription('Only images never used by any saved page, article or banner revision can be removed. The original file stays private for audit and recovery; it can be restored from Trash.')
                    ->modalSubmitActionLabel('Move to Trash')
                    ->action(function (CmsMediaAsset $record): void {
                        $actor = Filament::auth()->user();
                        abort_unless($actor instanceof User, 403);
                        try {
                            app(EditorialMediaTrash::class)->trash($actor, $record);
                            Notification::make()->title('Image moved to Trash')->success()->send();
                        } catch (ValidationException $exception) {
                            Notification::make()->title('Image cannot be deleted')
                                ->body(implode(' ', $exception->errors()['media'] ?? ['This image is in use.']))
                                ->danger()->send();
                        }
                    }),
                Action::make('restoreImage')->label('Restore image')->icon('heroicon-o-arrow-uturn-left')
                    ->visible(fn (CmsMediaAsset $record): bool => $record->isTrashed()
                        && (Filament::auth()->user()?->can('restore', $record) ?? false))
                    ->requiresConfirmation()
                    ->modalHeading('Restore this image to the library?')
                    ->action(function (CmsMediaAsset $record): void {
                        $actor = Filament::auth()->user();
                        abort_unless($actor instanceof User, 403);
                        app(EditorialMediaTrash::class)->restore($actor, $record);
                        Notification::make()->title('Image restored to the library')->success()->send();
                    }),
            ])->label('More')->icon('heroicon-o-ellipsis-vertical'),
        ])->toolbarActions([
            // This is a custom reversible Trash action, never Filament's hard
            // delete action. The service rechecks authorization and references.
            BulkAction::make('trashSelectedImages')
                ->label('Delete selected images')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->authorizeIndividualRecords('delete')
                ->requiresConfirmation()
                ->modalHeading('Move selected images to Trash?')
                ->modalDescription('Unused images will move to Trash and can be restored. Images referenced by any saved page, article or banner revision will be skipped; original files are retained.')
                ->modalSubmitActionLabel('Move unused images to Trash')
                ->deselectRecordsAfterCompletion()
                ->action(function (Collection $records): void {
                    $actor = Filament::auth()->user();
                    abort_unless($actor instanceof User, 403);
                    $result = app(EditorialMediaTrash::class)->trashBatch($actor, $records);
                    $notification = Notification::make()
                        ->title($result['moved'].' image(s) moved to Trash')
                        ->body($result['skipped'] > 0
                            ? $result['skipped'].' image(s) were skipped because they are in use or already in Trash.'
                            : 'Selected images were moved safely and can be restored from Trash.');
                    if ($result['skipped'] > 0 || $result['moved'] === 0) {
                        $notification->warning()->send();
                    } else {
                        $notification->success()->send();
                    }
                }),
        ])->defaultSort('created_at','desc');
    }

    /** Minimal list: technical information lives in the Details modal. */
    public static function listColumns(): array
    {
        return [
            ImageColumn::make('thumbnail')->label('Image')
                ->state(fn (CmsMediaAsset $record): string => route('gef.cms.media.preview', ['asset' => $record->getKey()]))
                ->height(64)->width(96),
            TextColumn::make('title')->label('Image title')
                ->state(fn (CmsMediaAsset $record): string => app(EditorialMediaMetadata::class)->current($record)['title'])
                ->searchable(query: static::titleSearch(...)),
            TextColumn::make('review_status')->label('Review')->badge()
                ->state(fn (CmsMediaAsset $record): string => app(EditorialMediaMetadata::class)->isReady($record) ? 'Reviewed' : 'Needs review')
                ->color(fn (string $state): string => $state === 'Reviewed' ? 'success' : 'warning'),
        ];
    }

    /** Image-first cards: only a photo and single-line title, nothing technical underneath. */
    public static function gridColumns(): array
    {
        return [
            Stack::make([
                ImageColumn::make('thumbnail')->label('Image')
                    ->state(fn (CmsMediaAsset $record): string => route('gef.cms.media.preview', ['asset' => $record->getKey()]))
                    ->imageWidth('100%')->imageHeight('220px')
                    ->alt(fn (CmsMediaAsset $record): string => app(EditorialMediaMetadata::class)->current($record)['alt_text'])
                    ->extraImgAttributes(['style' => 'object-fit:cover;border-radius:0.5rem;']),
                TextColumn::make('title')->label('Image title')
                    ->state(fn (CmsMediaAsset $record): string => app(EditorialMediaMetadata::class)->current($record)['title'])
                    ->weight(FontWeight::SemiBold)->limit(48)
                    ->searchable(query: static::titleSearch(...)),
            ])->space(1),
        ];
    }

    private static function titleSearch(Builder $query, string $search): Builder
    {
        return $query->where(function (Builder $q) use ($search): void {
            $q->where('title', 'ilike', '%'.$search.'%')
                ->orWhereHas('metadataRevisions',
                    fn (Builder $revisions): Builder => $revisions->where('title', 'ilike', '%'.$search.'%'));
        });
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('uploader', 'latestMetadata', 'latestLifecycleEvent');
    }

    public static function getPages(): array
    {
        return ['index'=>ListCmsMediaAssets::route('/'), 'create'=>CreateCmsMediaAsset::route('/create')];
    }
}
