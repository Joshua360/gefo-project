<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsBanners;

use App\Modules\PublicPortal\Filament\Resources\CmsBanners\Pages\CreateCmsBanner;
use App\Modules\PublicPortal\Filament\Resources\CmsBanners\Pages\EditCmsBanner;
use App\Modules\PublicPortal\Filament\Resources\CmsBanners\Pages\ListCmsBanners;
use App\Modules\PublicPortal\Models\Cms\CmsBanner;
use App\Modules\PublicPortal\Services\Cms\CmsContentReviewWorkflow;
use App\Modules\PublicPortal\Services\Cms\CmsBlockContent;
use App\Modules\PublicPortal\Filament\Forms\CmsMediaSelect;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class CmsBannerResource extends Resource
{
    protected static ?string $model = CmsBanner::class;
    protected static ?string $slug = 'banners';
    protected static ?string $modelLabel = 'homepage banner';
    protected static ?string $pluralModelLabel = 'homepage banners';
    protected static ?string $navigationLabel = 'Homepage banners';
    protected static string | \UnitEnum | null $navigationGroup = 'Website configuration';
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-rectangle-group';
    protected static ?int $navigationSort = 10;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Banner message')
                ->description('The headline and supporting text shown on the portal.')
                ->schema([
                    TextInput::make('slug')->label('Banner slug')->required()->maxLength(160)
                        ->regex('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/')
                        ->disabledOn('edit')->dehydrated(fn (string $operation): bool => $operation === 'create'),
                    TextInput::make('title')->label('Headline')->required()->maxLength(200),
                    Textarea::make('summary')->label('Supporting text')->maxLength(1000)->rows(3)->columnSpanFull(),
                ])->columns(2)->columnSpanFull(),
            Section::make('Banner image')
                ->description('Select a library image or keep the existing GEF fallback artwork.')
                ->schema([
                    CmsMediaSelect::make(),
                    Select::make('image_key')->label('Fallback illustration')->options(CmsBlockContent::IMAGES)->required(),
                    TextInput::make('image_alt')->label('Image alternative text')->required()->maxLength(200),
                ])->columns(2)->columnSpanFull(),
            Section::make('Button and display options')
                ->description('Set the link and ordering without publishing the draft.')
                ->schema([
                    TextInput::make('cta_label')->label('Button label')->maxLength(80),
                    Select::make('cta_target')->label('Button destination')->options(CmsBlockContent::TARGETS),
                    TextInput::make('sort_order')->label('Display order (lower first)')
                        ->integer()->minValue(0)->maxValue(9999)->default(100)->required(),
                    Toggle::make('enabled')->label('Include when published')->default(true)
                        ->helperText('Saving this preference does not publish the banner.'),
                ])->columns(2)->collapsible()->columnSpanFull(),
        ]);
    }
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('latestRevision.latestReviewEvent');
    }
    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('latestRevision.title')->label('Latest title')->searchable()->wrap(),
            TextColumn::make('slug')->searchable(),
            TextColumn::make('latestRevision.sort_order')->label('Draft order'),
            TextColumn::make('editorial_handoff')->label('Editorial handoff')->badge()
                ->state(fn (CmsBanner $record): string => $record->latestRevision
                    ? app(CmsContentReviewWorkflow::class)->state($record->latestRevision)['label'] : 'Not submitted')
                ->color(fn (string $state): string => match ($state) {
                    'Approved' => 'success', 'Awaiting review' => 'info',
                    'Changes requested' => 'danger', default => 'gray',
                }),
            TextColumn::make('latestRevision.revision_number')->label('Revision'),
            TextColumn::make('latestRevision.enabled')->label('Draft inclusion')->formatStateUsing(fn ($state): string => $state ? 'Included' : 'Hidden'),
            TextColumn::make('publication')->badge()->state(fn (CmsBanner $record): string => $record->published_revision_id === null ? 'Draft only' : 'Publication designated')
                ->color(fn (string $state): string => $state === 'Draft only' ? 'gray' : 'info'),
            TextColumn::make('updated_at')->dateTime()->sortable(),
        ])->recordActions([
            EditAction::make()->label('Edit draft'),
            Action::make('history')->label('Preview & history')->url(fn (CmsBanner $record): string => route('gef.cms.banners.history', ['banner'=>$record->getKey()]))->visible(fn (CmsBanner $record): bool => self::canView($record)),
        ])->defaultSort('updated_at', 'desc');
    }
    public static function getPages(): array
    {
        return ['index'=>ListCmsBanners::route('/'), 'create'=>CreateCmsBanner::route('/create'), 'edit'=>EditCmsBanner::route('/{record}/edit')];
    }
}
