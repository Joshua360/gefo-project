<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsCategories;

use App\Modules\PublicPortal\Filament\Resources\CmsCategories\Pages\CreateCmsCategory;
use App\Modules\PublicPortal\Filament\Resources\CmsCategories\Pages\ListCmsCategories;
use App\Modules\PublicPortal\Models\Cms\CmsCategory;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class CmsCategoryResource extends Resource
{
    protected static ?string $model = CmsCategory::class;
    protected static ?string $slug = 'news-categories';
    protected static ?string $modelLabel = 'news category';
    protected static ?string $pluralModelLabel = 'news categories';
    protected static ?string $navigationLabel = 'News categories';
    protected static string | \UnitEnum | null $navigationGroup = 'Content management';
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-tag';
    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(200),
            TextInput::make('slug')->required()->maxLength(160)
                ->regex('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/')
                ->helperText('Names and slugs stay fixed to preserve historical article labels.'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('slug')->searchable()->sortable(),
            TextColumn::make('article_revisions_count')->label('Saved article revisions')->sortable(),
            TextColumn::make('created_at')->dateTime()->sortable(),
        ])->defaultSort('name');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('articleRevisions');
    }

    public static function getPages(): array
    {
        return ['index' => ListCmsCategories::route('/'), 'create' => CreateCmsCategory::route('/create')];
    }
}
