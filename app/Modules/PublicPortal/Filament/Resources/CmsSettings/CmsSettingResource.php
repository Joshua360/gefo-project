<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsSettings;
use App\Modules\PublicPortal\Filament\Resources\CmsSettings\Pages\CreateCmsSetting;
use App\Modules\PublicPortal\Filament\Resources\CmsSettings\Pages\EditCmsSetting;
use App\Modules\PublicPortal\Filament\Resources\CmsSettings\Pages\ListCmsSettings;
use App\Modules\PublicPortal\Models\Cms\CmsSetting;
use App\Modules\PublicPortal\Services\Cms\CmsSiteConfiguration;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class CmsSettingResource extends Resource
{
    protected static ?string $model = CmsSetting::class;
    protected static ?string $slug = 'settings';
    protected static ?string $modelLabel = 'website settings';
    protected static ?string $pluralModelLabel = 'website settings';
    protected static ?string $navigationLabel = 'Website settings';
    protected static string | \UnitEnum | null $navigationGroup = 'Website configuration';
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-cog-6-tooth';
    protected static ?int $navigationSort = 30;
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('site_name')->label('Website name')->required()->maxLength(160),
            TextInput::make('tagline')->maxLength(200),
            TextInput::make('contact_email')->label('Public contact email')->email()->maxLength(254),
            TextInput::make('contact_phone')->label('Public contact phone')->maxLength(80),
            Textarea::make('contact_address')->label('Public contact address')->maxLength(500)->rows(3),
            Textarea::make('footer_text')->maxLength(1000)->rows(3),
            TextInput::make('seo_title')->label('Default SEO title')->maxLength(160),
            Textarea::make('seo_description')->label('Default SEO description')->maxLength(320)->rows(3),
            ...array_map(fn (string $key, string $name) => TextInput::make('social_'.$key)->label($name.' HTTPS URL')->maxLength(2048),array_keys(CmsSiteConfiguration::SOCIALS),array_values(CmsSiteConfiguration::SOCIALS)),
        ])->columns(2);
    }
    public static function getEloquentQuery(): Builder { return parent::getEloquentQuery()->with('latestRevision'); }
    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('site_name')->label('Website name')->state(fn (CmsSetting $record): string => $record->latestRevision?->content['site_name'] ?? '')->wrap(),

            TextColumn::make('latestRevision.revision_number')->label('Revision'),
            TextColumn::make('publication')->badge()->state(fn (CmsSetting $record): string => $record->published_revision_id === null ? 'Draft only' : 'Publication designated')
                ->color(fn (string $state): string => $state === 'Draft only' ? 'gray' : 'info'),
            TextColumn::make('updated_at')->dateTime()->sortable(),
        ])->recordActions([
            EditAction::make()->label('Edit draft'),
            Action::make('history')->label('Preview & history')->url(fn (CmsSetting $record): string => route('gef.cms.settings.history',['setting'=>$record->getKey()]))->visible(fn (CmsSetting $record): bool => self::canView($record)),
        ])->defaultSort('updated_at','desc');
    }
    public static function getPages(): array
    {
        return ['index'=>ListCmsSettings::route('/'),'create'=>CreateCmsSetting::route('/create'),'edit'=>EditCmsSetting::route('/{record}/edit')];
    }
}
