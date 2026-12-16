<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsMediaAssets;

use App\Modules\PublicPortal\Filament\Resources\CmsMediaAssets\Pages\CreateCmsMediaAsset;
use App\Modules\PublicPortal\Filament\Resources\CmsMediaAssets\Pages\ListCmsMediaAssets;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->required()->maxLength(200),
            TextInput::make('alt_text')->label('Alternative text')->required()->maxLength(300),
            TextInput::make('credit')->label('Photographer / credit')->maxLength(300)->columnSpanFull(),
            FileUpload::make('image')->label('Image file')->required()
                // This field receives a Livewire TEMPORARY file only. The service alone
                // writes the re-encoded image to the permanent private media disk.
                // Do not set ->disk(EditorialMediaLibrary::DISK) on this field.
                ->image()
                ->visibility('private')->preventFilePathTampering()
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                ->mimeTypeMap(['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'])
                ->maxSize(8192)->storeFiles(false)->columnSpanFull()
                ->helperText('JPEG, PNG or WebP, up to 8 MiB and 12 megapixels. Uploads are validated and saved privately when you create the record.'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            ImageColumn::make('thumbnail')
                ->label('Preview')
                ->state(fn (CmsMediaAsset $record): string => route('gef.cms.media.preview', ['asset' => $record->getKey()]))
                ->height(64)
                ->width(96),
            TextColumn::make('title')->searchable()->sortable(),
            TextColumn::make('alt_text')->label('Alternative text')->limit(65)->searchable(),
            TextColumn::make('mime_type')->label('Format')->badge(),
            TextColumn::make('width')->label('Dimensions')->formatStateUsing(fn ($state, CmsMediaAsset $record): string => $record->width.' x '.$record->height),
            TextColumn::make('size_bytes')->label('Size (KiB)')->formatStateUsing(fn ($state): string => number_format($state / 1024, 1))->sortable(),
            TextColumn::make('credit')->searchable()->toggleable(),
            TextColumn::make('uploader.email')->label('Uploaded by')->searchable(),
            TextColumn::make('created_at')->dateTime()->sortable(),
        ])->filters([
            SelectFilter::make('mime_type')->label('Format')->options(['image/jpeg'=>'JPEG','image/png'=>'PNG','image/webp'=>'WebP']),
        ])->recordActions([
            Action::make('preview')->label('Private preview')->url(fn (CmsMediaAsset $record): string => route('gef.cms.media.preview',['asset'=>$record->getKey()]))->openUrlInNewTab(),
        ])->defaultSort('created_at','desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('uploader');
    }

    public static function getPages(): array
    {
        return ['index'=>ListCmsMediaAssets::route('/'), 'create'=>CreateCmsMediaAsset::route('/create')];
    }
}
