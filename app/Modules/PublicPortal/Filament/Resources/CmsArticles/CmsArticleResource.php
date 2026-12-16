<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsArticles;

use App\Modules\PublicPortal\Filament\Resources\CmsArticles\Pages\CreateCmsArticle;
use App\Modules\PublicPortal\Filament\Resources\CmsArticles\Pages\EditCmsArticle;
use App\Modules\PublicPortal\Filament\Resources\CmsArticles\Pages\ListCmsArticles;
use App\Modules\PublicPortal\Models\Cms\CmsArticle;
use App\Modules\PublicPortal\Filament\Forms\CmsRichBody;
use App\Modules\PublicPortal\Filament\Forms\CmsMediaSelect;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Select;
use App\Modules\PublicPortal\Models\Cms\CmsCategory;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class CmsArticleResource extends Resource
{
    protected static ?string $model = CmsArticle::class;
    protected static ?string $slug = 'articles';
    protected static ?string $modelLabel = 'news article';
    protected static ?string $pluralModelLabel = 'news articles';
    protected static ?string $navigationLabel = 'News articles';
    protected static string | \UnitEnum | null $navigationGroup = 'Content management';
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-newspaper';
    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('slug')->label('Article slug')->required()->maxLength(160)
                ->regex('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/')
                ->disabledOn('edit')->dehydrated(fn (string $operation): bool => $operation === 'create')
                ->helperText('Lowercase letters, numbers and hyphens. Fixed after creation.'),
            TextInput::make('title')->required()->maxLength(200),
            Select::make('category_id')->label('News category')->options(fn (): array => CmsCategory::query()->orderBy('name')->pluck('name', 'id')->all())->searchable()->helperText('Optional. Create categories in News categories.'),
            CmsMediaSelect::make('media_asset_id', 'Featured photograph'),
            Textarea::make('summary')->rows(3)->maxLength(1000)->columnSpanFull(),
            CmsRichBody::make('Article content'),
        ])->columns(2);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('latestRevision.category');
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('latestRevision.title')->label('Latest title')->searchable()->wrap(),
            TextColumn::make('latestRevision.category.name')->label('Category')->placeholder('Uncategorised'),
            TextColumn::make('slug')->searchable()->sortable(),
            TextColumn::make('latestRevision.revision_number')->label('Revision')->placeholder('-'),
            TextColumn::make('publication')->label('Publication')->badge()
                ->state(fn (CmsArticle $record): string => self::publicationLabel($record))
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
                ->url(fn (CmsArticle $record): string => route('gef.cms.articles.history', ['article' => $record->getKey()]))
                ->visible(fn (CmsArticle $record): bool => self::canView($record)),
        ])->defaultSort('updated_at', 'desc');
    }

    public static function publicationLabel(CmsArticle $page): string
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
            'index' => ListCmsArticles::route('/'),
            'create' => CreateCmsArticle::route('/create'),
            'edit' => EditCmsArticle::route('/{record}/edit'),
        ];
    }
}
