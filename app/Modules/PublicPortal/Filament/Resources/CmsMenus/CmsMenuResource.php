<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsMenus;
use App\Modules\PublicPortal\Filament\Resources\CmsMenus\Pages\CreateCmsMenu;
use App\Modules\PublicPortal\Filament\Resources\CmsMenus\Pages\EditCmsMenu;
use App\Modules\PublicPortal\Filament\Resources\CmsMenus\Pages\ListCmsMenus;
use App\Modules\PublicPortal\Models\Cms\CmsMenu;
use App\Modules\PublicPortal\Services\Cms\CmsSiteConfiguration;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class CmsMenuResource extends Resource
{
    protected static ?string $model = CmsMenu::class;
    protected static ?string $slug = 'menus';
    protected static ?string $modelLabel = 'navigation menu';
    protected static ?string $pluralModelLabel = 'navigation menus';
    protected static ?string $navigationLabel = 'Navigation menus';
    protected static string | \UnitEnum | null $navigationGroup = 'Website configuration';
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-bars-3';
    protected static ?int $navigationSort = 20;
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('location')->options(CmsSiteConfiguration::LOCATIONS)->required()->disabledOn('edit')->dehydrated(fn (string $operation): bool => $operation === 'create'),
            Repeater::make('items')->label('Ordered navigation links')->schema([
                TextInput::make('label')->required()->maxLength(100),
                Select::make('target')->options(CmsSiteConfiguration::TARGETS)->required(),
                TextInput::make('external_url')->label('HTTPS URL (external links only)')->maxLength(2048),
                Toggle::make('enabled')->label('Include when published')->default(true)->required(),
                Toggle::make('new_tab')->label('Open in a new tab')->default(false)->required(),
            ])->defaultItems(0)->maxItems(20)->columns(2)->columnSpanFull()->reorderable()->collapsible()->addActionLabel('Add link'),
        ])->columns(2);
    }
    public static function getEloquentQuery(): Builder { return parent::getEloquentQuery()->with('latestRevision'); }
    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('location')->label('Menu location')->formatStateUsing(fn (string $state): string => CmsSiteConfiguration::LOCATIONS[$state] ?? $state),
            TextColumn::make('links')->label('Links')->state(fn (CmsMenu $record): int => count($record->latestRevision?->content['items'] ?? [])),
            TextColumn::make('latestRevision.revision_number')->label('Revision'),
            TextColumn::make('publication')->badge()->state(fn (CmsMenu $record): string => $record->published_revision_id === null ? 'Draft only' : 'Publication designated')
                ->color(fn (string $state): string => $state === 'Draft only' ? 'gray' : 'info'),
            TextColumn::make('updated_at')->dateTime()->sortable(),
        ])->recordActions([
            EditAction::make()->label('Edit draft'),
            Action::make('history')->label('Preview & history')->url(fn (CmsMenu $record): string => route('gef.cms.menus.history',['menu'=>$record->getKey()]))->visible(fn (CmsMenu $record): bool => self::canView($record)),
        ])->defaultSort('updated_at','desc');
    }
    public static function getPages(): array
    {
        return ['index'=>ListCmsMenus::route('/'),'create'=>CreateCmsMenu::route('/create'),'edit'=>EditCmsMenu::route('/{record}/edit')];
    }
}
