<?php
namespace App\Modules\PublicPortal\Filament\Resources\CmsPages;

use App\Modules\PublicPortal\Filament\Resources\CmsPages\Pages\CreateCmsPage;
use App\Modules\PublicPortal\Filament\Resources\CmsPages\Pages\EditCmsPage;
use App\Modules\PublicPortal\Filament\Resources\CmsPages\Pages\ListCmsPages;
use App\Modules\PublicPortal\Models\Cms\CmsPage;
use App\Modules\PublicPortal\Filament\Forms\CmsRichBody;
use App\Modules\PublicPortal\Services\Cms\PublishedPortalContent;
use App\Modules\PublicPortal\Services\Cms\CmsPageEditorialReview;
use App\Modules\PublicPortal\Services\Cms\CmsPageReviewWorkflow;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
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
            Section::make('Page identity')
                ->description('Choose the permanent page address and the text that identifies this page in the CMS.')
                ->schema([
                    TextInput::make('slug')->label('Page slug')->required()->maxLength(160)
                        ->regex('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/')
                        ->disabledOn('edit')->live(onBlur: true)
                        ->dehydrated(fn (string $operation): bool => $operation === 'create')
                        ->helperText('Use home, about, cycles, projects, news, gallery, documents, community or contact for a built-in template. Other slugs create pages at /portal/pages/{slug}. Fixed after creation.'),
                    Hidden::make('template_key')->default('standard'),
                    TextInput::make('title')->label('Page title')->required()->maxLength(200),
                    Textarea::make('summary')->label('Page summary')->rows(3)->maxLength(1000)->columnSpanFull(),
                ])->columns(2)->columnSpanFull(),
            Section::make('Introduction (optional)')
                ->description('Use this only if the page needs a separate introduction above its designed sections.')
                ->schema([
                    CmsRichBody::make('Optional page introduction')->required(false)
                        ->helperText('You can leave this blank and build the entire page from GEF sections.'),
                ])->collapsible()->collapsed()->columnSpanFull(),
            Section::make('GEF page sections')
                ->description('Add approved layouts and change their order. Collapsed sections display their headings so you can navigate long pages easily.')
                ->schema([\App\Modules\PublicPortal\Filament\Forms\CmsPageBlocks::make()])
                ->columnSpanFull(),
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
            TextColumn::make('slug')->searchable()->sortable(),
            TextColumn::make('latestRevision.revision_number')->label('Revision')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('publication')->label('Publication')->badge()
                ->state(fn (CmsPage $record): string => self::publicationLabel($record))
                ->color(fn (string $state): string => match ($state) {
                    'Published' => 'success', 'Published + draft' => 'info',
                    'Not yet public' => 'warning', default => 'gray',
                }),
            TextColumn::make('editorial_review')->label('Draft checks')->badge()
                ->state(fn (CmsPage $record): string => $record->latestRevision
                    ? app(CmsPageEditorialReview::class)->inspect($record, $record->latestRevision)['label']
                    : 'Missing revision')
                ->color(fn (string $state): string => match ($state) {
                    'Checks passed' => 'success', 'Review recommended' => 'warning',
                    default => 'danger',
                }),
            TextColumn::make('review_state')->label('Editorial handoff')->badge()
                ->state(fn (CmsPage $record): string => $record->latestRevision
                    ? app(CmsPageReviewWorkflow::class)->state($record->latestRevision)['label']
                    : 'Missing revision')
                ->color(fn (string $state): string => match ($state) {
                    'Approved' => 'success', 'Awaiting review' => 'info',
                    'Changes requested' => 'warning', default => 'gray',
                }),
            TextColumn::make('updated_at')->label('Last edited')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
        ])->filters([
            Filter::make('unpublished')->label('Never published')
                ->query(fn (Builder $query): Builder => $query->whereNull('published_revision_id')),
            Filter::make('published')->label('Currently published')
                ->query(fn (Builder $query): Builder => $query->published()),
        ])->recordActions([
            EditAction::make()->label('Edit page'),
            Action::make('preview')->label('Preview draft')
                ->url(fn (CmsPage $record): string => route('gef.cms.pages.full-preview', ['page' => $record->getKey()]))
                ->openUrlInNewTab()
                ->visible(fn (CmsPage $record): bool => self::canView($record)),
            Action::make('history')->label('Review & history')
                ->url(fn (CmsPage $record): string => route('gef.cms.pages.history', ['page' => $record->getKey()]))
                ->visible(fn (CmsPage $record): bool => self::canView($record)),
            Action::make('published')->label('Open published page')
                ->url(fn (CmsPage $record): string => app(PublishedPortalContent::class)->pageUrl($record->slug))
                ->openUrlInNewTab()
                ->visible(fn (CmsPage $record): bool => $record->published_revision_id !== null
                    && $record->published_at !== null && $record->published_at->lte(now())),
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
