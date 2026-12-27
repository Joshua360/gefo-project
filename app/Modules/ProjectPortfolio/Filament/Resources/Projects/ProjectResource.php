<?php

namespace App\Modules\ProjectPortfolio\Filament\Resources\Projects;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Filament\RiskFlagsRelationManager;
use App\Modules\AnalyticsIntelligence\Filament\StarText;
use App\Modules\AnalyticsIntelligence\Filament\UpdateRequestsRelationManager;
use App\Modules\IdentityAdministration\Access\StaffAccess;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\CountiesRelationManager;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\GefDisbursementsRelationManager;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\GefResultsRelationManager;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\IndicatorFiguresRelationManager;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\IndicatorsRelationManager;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\MilestonesRelationManager;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\PirRatingsRelationManager;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\ProgressUpdatesRelationManager;
use App\Modules\MonitoringEvaluation\Filament\RelationManagers\ReportedDisbursementsRelationManager;
use App\Modules\ProjectPortfolio\Enums\FocalArea;
use App\Modules\ProjectPortfolio\Enums\KenyaCount;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages\ListProjects;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\Pages\ViewProject;
use App\Modules\ProjectPortfolio\Filament\Resources\ReviewItems\ReviewItemResource;
use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunResource;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFields;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFieldText;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\County;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Models\ProjectOverride;
use App\Modules\ProjectPortfolio\Support\GefWebsite;
use App\Modules\ProjectPortfolio\Support\KenyasPart;
use Closure;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationGroup;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The Projects screen (step 6c): every project the signed-in user reaches,
 * drafts included, with what GEF sent, the staff corrections and what waits
 * in the review queue. Clerks send a draft for approval, and an approver
 * publishes it from Approvals (step 9a); approvers and the super admin take
 * a project off the public site here (ProjectActions).
 * Who sees which projects is Project::scopeVisibleTo's rule; ProjectPolicy
 * says who may open the screen.
 */
final class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $slug = 'projects';

    protected static ?string $modelLabel = 'project';

    protected static ?string $navigationLabel = 'Projects';

    protected static string|\UnitEnum|null $navigationGroup = 'Projects';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-folder';

    protected static ?int $navigationSort = 5;

    /** The focal-area filter's choice for projects that have none yet. */
    public const string NO_FOCAL_AREAS = 'none';

    public static function getRecordTitle(?Model $record): string
    {
        return $record instanceof Project ? $record->auditName() : 'Project';
    }

    /**
     * The details page's address holds the project's id. Anything that isn't
     * an id the database could hold is no project: a 404, not a database
     * error.
     */
    public static function resolveRecordRouteBinding(int|string $key, ?Closure $modifyQuery = null): ?Model
    {
        if (preg_match('/^[1-9][0-9]{0,17}$/', (string) $key) !== 1) {
            return null;
        }

        return parent::resolveRecordRouteBinding($key, $modifyQuery);
    }

    /**
     * Only projects the user reaches, with what the list and the details
     * read.
     *
     * @return Builder<Project>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<Project> $projects */
        $projects = parent::getEloquentQuery();
        $user = Filament::auth()->user();

        if (! $user instanceof User) {
            return $projects->whereRaw('1 = 0');
        }

        return $projects
            ->visibleTo($user)
            ->with(['cycle', 'implementingAgencies', 'locations', 'overrides.user:id,name', 'publicationApproval', 'correctionApproval', 'focalAreasApproval'])
            ->withCount('openReviewItems');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('gef_project_id')
                    ->label('GEF ID')
                    ->searchable()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => self::byGefId($query, $direction)),
                TextColumn::make('gef_title')
                    ->label('Title')
                    ->searchable()
                    ->sortable()
                    ->limit(90)
                    ->wrap()
                    ->description(fn (Project $record): ?string => match (true) {
                        $record->source === ProjectSource::Manual => 'Entered by hand',
                        $record->gef_left_feed_at !== null => 'No longer in GEF’s feed',
                        default => null,
                    }),
                TextColumn::make('cycle.code')
                    ->label('Cycle')
                    ->description(fn (Project $record): ?string => with(ProjectText::cycleOrigin($record), static fn (?string $origin): ?string => $origin === null ? null : ucfirst($origin)))
                    ->placeholder('-'),
                TextColumn::make('gef_stage')
                    ->label('Status')
                    ->formatStateUsing(fn (ProjectStage $state): string => $state->label()),
                TextColumn::make('focalAreas')
                    ->label('Focal areas')
                    ->state(fn (Project $record): ?string => ProjectText::focalAreas($record))
                    ->placeholder('None set')
                    ->wrap(),
                TextColumn::make('agencies')
                    ->label('Agencies')
                    ->state(fn (Project $record): string => ProjectText::agencies($record))
                    ->placeholder('-'),
                TextColumn::make('visibility')
                    ->label('Public site')
                    ->badge()
                    ->formatStateUsing(fn (Project $record): string => ProjectText::visibility($record))
                    ->color(fn (Project $record): string => $record->visibility === ProjectVisibility::Published ? 'success' : 'gray')
                    ->description(fn (Project $record): ?string => ProjectText::publishedOn($record)),
                TextColumn::make('open_review_items_count')
                    ->label('Review queue')
                    ->badge()
                    ->formatStateUsing(fn (int $state): string => $state === 0 ? 'Nothing waits' : ($state === 1 ? '1 item waits' : "{$state} items wait"))
                    ->color(fn (int $state): string => $state === 0 ? 'gray' : 'warning')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('visibility')
                    ->label('Public site')
                    ->options([
                        ProjectVisibility::Draft->value => 'Draft',
                        ProjectVisibility::Published->value => 'Published',
                    ]),
                SelectFilter::make('cycle_id')
                    ->label('Cycle')
                    ->options(fn (): array => Cycle::query()->orderBy('starts_on')->pluck('code', 'id')->all()),
                SelectFilter::make('focal_area')
                    ->label('Focal area')
                    ->options([...FocalArea::options(), self::NO_FOCAL_AREAS => 'None set'])
                    ->query(function (Builder $query, array $data): void {
                        $value = $data['value'] ?? null;

                        if ($value === self::NO_FOCAL_AREAS) {
                            $query->whereRaw("projects.gef_focal_areas = '[]'::jsonb");
                        } elseif (is_string($value) && FocalArea::tryFrom($value) !== null) {
                            $query->whereJsonContains('projects.gef_focal_areas', $value);
                        }
                    }),
                SelectFilter::make('agency')
                    ->label('Agency')
                    ->options(fn (): array => Agency::query()->orderBy('code')->pluck('code', 'id')->all())
                    ->searchable()
                    ->query(function (Builder $query, array $data): void {
                        if (! is_numeric($data['value'] ?? null)) {
                            return;
                        }

                        $query->whereHas('implementingAgencies', static function (Builder $agencies) use ($data): void {
                            $agencies->whereKey((int) $data['value']);
                        });
                    }),
                SelectFilter::make('county')
                    ->label('County')
                    ->options(fn (): array => County::choices())
                    ->searchable()
                    ->query(function (Builder $query, array $data): void {
                        if (! is_numeric($data['value'] ?? null)) {
                            return;
                        }

                        $query->whereHas('counties', static function (Builder $counties) use ($data): void {
                            $counties->whereKey((int) $data['value']);
                        });
                    }),
                SelectFilter::make('review')
                    ->label('Review queue')
                    ->options(['waiting' => 'Items wait', 'clear' => 'Nothing waits'])
                    ->query(function (Builder $query, array $data): void {
                        match ($data['value'] ?? null) {
                            'waiting' => $query->has('openReviewItems'),
                            'clear' => $query->doesntHave('openReviewItems'),
                            default => null,
                        };
                    }),
                SelectFilter::make('counts')
                    ->label('In Kenya’s totals')
                    ->options(KenyaCount::options())
                    ->query(function (Builder $query, array $data): void {
                        $count = is_string($data['value'] ?? null) ? KenyaCount::tryFrom($data['value']) : null;

                        if ($count !== null) {
                            $query->whereRaw('('.KenyasPart::sql().') = ?', [$count->value]);
                        }
                    }),
                SelectFilter::make('source')
                    ->label('Source')
                    ->options([
                        ProjectSource::Iati->value => 'GEF’s sources',
                        ProjectSource::Manual->value => 'Entered by hand',
                    ]),
            ])
            ->recordActions([
                ViewAction::make()->label('Details'),
                ProjectActions::sendForApproval(),
                ProjectActions::openApproval(),
                ProjectActions::unpublish(),
            ])
            ->toolbarActions([])
            ->defaultSort(fn (Builder $query, string $direction): Builder => self::byGefId($query, $direction));
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Project')
                ->columns(2)
                ->schema([
                    TextEntry::make('gef_project_id')->label('GEF ID'),
                    TextEntry::make('visibility')
                        ->label('Public site')
                        ->badge()
                        ->formatStateUsing(fn (Project $record): string => ProjectText::visibility($record))
                        ->color(fn (Project $record): string => $record->visibility === ProjectVisibility::Published ? 'success' : 'gray')
                        ->helperText(fn (Project $record): ?string => $record->published_at === null ? null : 'Since '.ProjectText::publishedOn($record).' Nairobi time'),
                    TextEntry::make('gef_title')
                        ->label('Title')
                        ->hint(fn (Project $record): ?string => self::correctedHint($record, 'gef_title'))
                        ->hintColor('warning')
                        ->columnSpanFull(),
                    TextEntry::make('source')
                        ->label('Source')
                        ->state(fn (Project $record): string => ProjectText::source($record)),
                    TextEntry::make('gef_source_as_of')
                        ->label('GEF data as of')
                        ->date('j M Y')
                        ->placeholder('-'),
                    TextEntry::make('gefPage')
                        ->label('On GEF’s website')
                        ->state(fn (Project $record): ?string => GefWebsite::projectPage($record))
                        ->url(fn (Project $record): ?string => GefWebsite::projectPage($record), shouldOpenInNewTab: true)
                        ->placeholder('-'),
                    TextEntry::make('publicPage')
                        ->label('On the public site')
                        ->state(fn (Project $record): ?string => self::publicPage($record))
                        ->url(fn (Project $record): ?string => self::publicPage($record), shouldOpenInNewTab: true)
                        ->placeholder('Not published'),
                ]),
            Section::make('Review queue')
                ->visible(fn (Project $record): bool => ProjectText::waiting($record) > 0)
                ->schema([
                    TextEntry::make('waitingItems')
                        ->label('Waiting for a decision')
                        ->state(fn (Project $record): string => ProjectText::waitingItems($record))
                        ->helperText('The project can’t be published until they are decided.')
                        ->url(fn (): ?string => ReviewItemResource::canViewAny() ? ReviewItemResource::getUrl('index') : null),
                ]),
            Section::make('Details')
                ->description('What the portal shows. Fields staff corrected are marked, and listed under Corrections with GEF’s value.')
                ->columns(3)
                ->schema([
                    TextEntry::make('cycle')
                        ->label('Cycle')
                        ->state(fn (Project $record): ?string => ProjectText::cycle($record))
                        ->placeholder('None'),
                    TextEntry::make('gef_stage')
                        ->label('Status')
                        ->formatStateUsing(fn (ProjectStage $state): string => $state->label())
                        ->hint(fn (Project $record): ?string => self::correctedHint($record, 'gef_stage'))
                        ->hintColor('warning'),
                    TextEntry::make('focalAreas')
                        ->label('Focal areas')
                        ->state(fn (Project $record): ?string => ProjectText::focalAreas($record))
                        ->placeholder('None set yet')
                        ->helperText(fn (Project $record): string => ProjectText::focalAreasSource($record)),
                    TextEntry::make('starUse')
                        ->label('STAR use')
                        ->state(fn (Project $record): string => StarText::use($record))
                        ->helperText(fn (Project $record): ?string => $record->starUse?->note === null ? null : "Source: {$record->starUse->note}")
                        ->visible(fn (): bool => self::seesStar()),
                    TextEntry::make('gef_scope')
                        ->label('Scope')
                        ->state(fn (Project $record): ?string => $record->gef_scope?->label())
                        ->placeholder('-')
                        ->hint(fn (Project $record): ?string => self::correctedHint($record, 'gef_scope'))
                        ->hintColor('warning'),
                    TextEntry::make('gef_project_type')
                        ->label('Project type')
                        ->state(fn (Project $record): ?string => $record->gef_project_type?->label())
                        ->placeholder('-')
                        ->hint(fn (Project $record): ?string => self::correctedHint($record, 'gef_project_type'))
                        ->hintColor('warning'),
                    TextEntry::make('gef_funding_source')
                        ->label('Funding source')
                        ->state(fn (Project $record): ?string => $record->gef_funding_source?->label())
                        ->placeholder('-')
                        ->hint(fn (Project $record): ?string => self::correctedHint($record, 'gef_funding_source'))
                        ->hintColor('warning'),
                    TextEntry::make('gef_approval_date')
                        ->label('Approval date')
                        ->date('j M Y')
                        ->placeholder('-')
                        ->hint(fn (Project $record): ?string => self::correctedHint($record, 'gef_approval_date'))
                        ->hintColor('warning'),
                    TextEntry::make('gef_start_date')
                        ->label('Start date')
                        ->date('j M Y')
                        ->placeholder('-')
                        ->hint(fn (Project $record): ?string => self::correctedHint($record, 'gef_start_date'))
                        ->hintColor('warning'),
                    TextEntry::make('gef_end_date')
                        ->label('End date')
                        ->date('j M Y')
                        ->placeholder('-')
                        ->hint(fn (Project $record): ?string => self::correctedHint($record, 'gef_end_date'))
                        ->hintColor('warning'),
                    TextEntry::make('gef_kenya_share_percent')
                        ->label('Kenya’s share')
                        ->state(fn (Project $record): ?string => $record->gef_kenya_share_percent === null ? null : SyncedFieldText::value('gef_kenya_share_percent', $record->gef_kenya_share_percent))
                        ->placeholder('-')
                        ->hint(fn (Project $record): ?string => self::correctedHint($record, 'gef_kenya_share_percent'))
                        ->hintColor('warning'),
                    TextEntry::make('gef_grant_usd')
                        ->label('GEF grant (USD)')
                        ->numeric(2)
                        ->placeholder('-')
                        ->hint(fn (Project $record): ?string => self::correctedHint($record, 'gef_grant_usd'))
                        ->hintColor('warning'),
                    TextEntry::make('gef_co_financing_usd')
                        ->label('Co-financing (USD)')
                        ->numeric(2)
                        ->placeholder('-')
                        ->hint(fn (Project $record): ?string => self::correctedHint($record, 'gef_co_financing_usd'))
                        ->hintColor('warning'),
                    TextEntry::make('kenyasPart')
                        ->label('In Kenya’s totals')
                        ->state(fn (Project $record): string => ProjectText::kenyasPart($record)),
                    TextEntry::make('gef_countries')
                        ->label('Countries')
                        ->state(fn (Project $record): string => implode(', ', $record->gef_countries))
                        ->placeholder('-')
                        ->hint(fn (Project $record): ?string => self::correctedHint($record, 'gef_countries'))
                        ->hintColor('warning')
                        ->columnSpanFull(),
                    TextEntry::make('agencies')
                        ->label('Implementing agencies')
                        ->state(fn (Project $record): string => ProjectText::agencies($record))
                        ->placeholder('None the portal knows')
                        ->hint(fn (Project $record): ?string => self::correctedHint($record, SyncedFields::IMPLEMENTING_AGENCIES))
                        ->hintColor('warning'),
                    TextEntry::make('gef_executing_partners')
                        ->label('Executing partners')
                        ->state(fn (Project $record): string => implode(', ', $record->gef_executing_partners))
                        ->placeholder('-')
                        ->hint(fn (Project $record): ?string => self::correctedHint($record, 'gef_executing_partners'))
                        ->hintColor('warning')
                        ->columnSpan(2),
                    TextEntry::make('gef_sectors')
                        ->label('Sectors')
                        ->state(fn (Project $record): string => implode(', ', $record->gef_sectors))
                        ->placeholder('-')
                        ->hint(fn (Project $record): ?string => self::correctedHint($record, 'gef_sectors'))
                        ->hintColor('warning')
                        ->columnSpanFull(),
                    TextEntry::make('locations')
                        ->label('Locations')
                        ->state(fn (Project $record): string => ProjectText::locations($record))
                        ->placeholder('-')
                        ->hint(fn (Project $record): ?string => self::correctedHint($record, SyncedFields::LOCATIONS))
                        ->hintColor('warning')
                        ->columnSpanFull(),
                    TextEntry::make('gef_description')
                        ->label('Description')
                        ->placeholder('GEF gives none')
                        ->hint(fn (Project $record): ?string => self::correctedHint($record, 'gef_description'))
                        ->hintColor('warning')
                        ->columnSpanFull(),
                ]),
            Section::make('Corrections')
                ->description('Fields staff corrected. The portal shows its value; GEF’s is kept, and the sync asks again only if GEF changes it.')
                ->visible(fn (Project $record): bool => $record->overrides->isNotEmpty())
                ->schema([
                    RepeatableEntry::make('overrides')
                        ->hiddenLabel()
                        ->columns(3)
                        ->schema([
                            TextEntry::make('field')
                                ->label('Field')
                                ->formatStateUsing(fn (string $state): string => SyncedFieldText::label($state)),
                            TextEntry::make('value')
                                ->label('The portal shows')
                                ->state(fn (ProjectOverride $record): string => SyncedFieldText::value($record->field, $record->value)),
                            TextEntry::make('gef_value')
                                ->label('GEF says')
                                ->state(fn (ProjectOverride $record): string => SyncedFieldText::value($record->field, $record->gef_value)),
                            TextEntry::make('reason')
                                ->label('Reason')
                                ->columnSpan(2),
                            TextEntry::make('corrected')
                                ->label('By')
                                ->state(fn (ProjectOverride $record): string => ($record->user->name ?? 'Unknown').', '
                                    .$record->updated_at?->setTimezone(SyncRunResource::displayTimezone())->format('j M Y, H:i')),
                        ]),
                ]),
        ]);
    }

    /**
     * The project's tracking data (F02), as tabs under its details: each table
     * shows itself to whoever may see the project's internal page. GEF's own
     * figures sit in the same tab as the agency's, below them. Progress
     * updates, next to milestones, are what the public page shows of them,
     * so they go through Approvals.
     */
    public static function getRelations(): array
    {
        return [
            MilestonesRelationManager::class,
            ProgressUpdatesRelationManager::class,
            RelationGroup::make('Disbursement', [
                ReportedDisbursementsRelationManager::class,
                GefDisbursementsRelationManager::class,
            ]),
            RelationGroup::make('Results', [
                IndicatorsRelationManager::class,
                IndicatorFiguresRelationManager::class,
                GefResultsRelationManager::class,
            ]),
            PirRatingsRelationManager::class,
            CountiesRelationManager::class,
            RiskFlagsRelationManager::class,
            UpdateRequestsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProjects::route('/'),
            'view' => ViewProject::route('/{record}'),
        ];
    }

    /** "Corrected" beside a field staff corrected, so nobody takes it for GEF's value. */
    /** STAR figures (step 10e) are for those who see the dashboard. */
    private static function seesStar(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && app(StaffAccess::class)->canViewDashboard($user);
    }

    private static function correctedHint(Project $project, string $field): ?string
    {
        return ProjectText::isCorrected($project, $field) ? 'Corrected' : null;
    }

    /** The project's public page, once it is published. */
    private static function publicPage(Project $project): ?string
    {
        return $project->visibility === ProjectVisibility::Published
            ? route('gef.portal.projects.show', ['gefId' => $project->gef_project_id])
            : null;
    }

    /**
     * GEF's IDs are numbers stored as text: shorter first, so 18 comes before 10589.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    private static function byGefId(Builder $query, string $direction): Builder
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        return $query
            ->orderByRaw("length(projects.gef_project_id) {$direction}")
            ->orderBy('projects.gef_project_id', $direction);
    }
}
