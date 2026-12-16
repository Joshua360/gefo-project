<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsPages;

use App\Modules\PublicPortal\Filament\Resources\CmsPages\Pages\CreateCmsPage;
use App\Modules\PublicPortal\Filament\Resources\CmsPages\Pages\EditCmsPage;
use App\Modules\PublicPortal\Filament\Resources\CmsPages\Pages\ListCmsPages;
use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Filament\Forms\CmsRichBody;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class CmsPageResource extends Resource
{
    protected static ?string $model = CmsPage::class;
    protected static ?string $slug = 'pages';
    protected static ?string $modelLabel = 'website page';
    protected static ?string $pluralModelLabel = 'website pages';
    protected static ?string $navigationLabel = 'Website pages';
    protected static string | \UnitEnum | null $navigationGroup = 'Content management';
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-document-text';
    protected static ?int $navigationSort = 10;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('slug')->label('Page slug')->required()->maxLength(160)
                ->regex('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/')
                ->disabledOn('edit')->dehydrated(fn (string $operation): bool => $operation === 'create')
                ->helperText('Lowercase letters, numbers and hyphens. Fixed after creation.'),
            TextInput::make('title')->required()->maxLength(200),
            Textarea::make('summary')->rows(3)->maxLength(1000)->columnSpanFull(),
            CmsRichBody::make('Page content'),
            \App\Modules\PublicPortal\Filament\Forms\CmsPageBlocks::make(),
        ])->columns(2);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('latestRevision');
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('latestRevision.title')->label('Latest title')->searchable()->wrap(),
            TextColumn::make('slug')->searchable()->sortable(),
            TextColumn::make('latestRevision.revision_number')->label('Revision')->placeholder('-'),
            TextColumn::make('publication')->label('Publication')->badge()
                ->state(fn (CmsPage $record): string => self::publicationLabel($record))
                ->color(fn (string $state): string => match ($state) {
                    'Published' => 'success', 'Published + draft' => 'info',
                    'Not yet public' => 'warning', default => 'gray',
                }),
            TextColumn::make('updated_at')->label('Last edited')->dateTime()->sortable(),
        ])->filters([
            Filter::make('unpublished')->label('Never published')
                ->query(fn (Builder $query): Builder => $query->whereNull('published_revision_id')),
            Filter::make('published')->label('Currently published')
                ->query(fn (Builder $query): Builder => $query->published()),
        ])->recordActions([
            EditAction::make()->label('Edit draft'),
            Action::make('history')->label('Preview & history')
                ->url(fn (CmsPage $record): string => route('gef.cms.pages.history', ['page' => $record->getKey()]))
                ->visible(fn (CmsPage $record): bool => self::canView($record)),
        ])->defaultSort('updated_at', 'desc');
    }

    public static function publicationLabel(CmsPage $page): string
    {
        if ($page->published_revision_id === null) {
            return 'Draft only';
        }
        if ($page->published_at === null || $page->published_at->isFuture()) {
            return 'Not yet public';
        }
        return (string) $page->published_revision_id === (string) $page->latestRevision?->getKey()
            ? 'Published' : 'Published + draft';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCmsPages::route('/'),
            'create' => CreateCmsPage::route('/create'),
            'edit' => EditCmsPage::route('/{record}/edit'),
        ];
    }
}
