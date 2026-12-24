<?php

namespace App\Modules\ProjectPortfolio\Filament\Resources\ReviewItems;

use App\Models\User;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Filament\Resources\ReviewItems\Pages\ListReviewItems;
use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunResource;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeStatus;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The review queue (step 6b, DC2): what the GEF sync found that needs a
 * person, oldest first. Clerks, OFP approvers and the super admin accept
 * GEF's value or keep the portal's, confirm new projects and their cycle,
 * link or add the agencies GEF names, and acknowledge projects that left
 * GEF's feed. Items are read-only otherwise. See SyncChangePolicy and
 * ReviewItemActions.
 */
final class ReviewItemResource extends Resource
{
    protected static ?string $model = SyncChange::class;

    protected static ?string $slug = 'gef-review';

    protected static ?string $modelLabel = 'review item';

    protected static ?string $navigationLabel = 'Review queue';

    protected static string|\UnitEnum|null $navigationGroup = 'Projects';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-inbox-stack';

    protected static ?int $navigationSort = 20;

    /** The project relations the list and the details read. */
    private const array PROJECT_RELATIONS = ['project.cycle', 'project.implementingAgencies', 'project.locations', 'project.overrides'];

    public static function getRecordTitle(?Model $record): string
    {
        return $record instanceof SyncChange ? "Item #{$record->id}" : 'Item';
    }

    /** How many items wait for the signed-in user, beside the menu entry. */
    public static function getNavigationBadge(): ?string
    {
        $waiting = self::reachable(SyncChange::query())->open()->count();

        return $waiting === 0 ? null : (string) $waiting;
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Items waiting for a decision';
    }

    /**
     * Items the sync applied by itself are history, not questions, so they
     * aren't listed; neither are items on projects the user can't reach.
     *
     * @return Builder<SyncChange>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<SyncChange> $items */
        $items = parent::getEloquentQuery();

        return self::reachable($items)
            ->where('status', '!=', SyncChangeStatus::Applied->value)
            ->with([...self::PROJECT_RELATIONS, 'run:id,created_at', 'resolvedBy:id,name']);
    }

    public static function table(Table $table): Table
    {
        $timezone = SyncRunResource::displayTimezone();

        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('Item')
                    ->formatStateUsing(fn (int $state): string => "#{$state}")
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Found (Nairobi time)')
                    ->dateTime('j M Y, H:i', $timezone)
                    ->sortable(),
                TextColumn::make('project.gef_title')
                    ->label('Project')
                    ->state(fn (SyncChange $record): string => ReviewItemText::project($record))
                    ->description(fn (SyncChange $record): ?string => match (true) {
                        $record->project->source === ProjectSource::Manual => 'Entered by hand',
                        $record->project->gef_left_feed_at !== null => 'No longer in GEF’s feed',
                        default => null,
                    })
                    ->wrap(),
                TextColumn::make('kind')
                    ->label('What')
                    ->badge()
                    ->state(fn (SyncChange $record): string => ReviewItemText::what($record))
                    ->color(fn (SyncChange $record): string => ReviewItemText::color($record))
                    ->description(fn (SyncChange $record): ?string => ReviewItemText::field($record)),
                TextColumn::make('gefSays')
                    ->label('GEF says')
                    ->state(fn (SyncChange $record): ?string => ReviewItemText::gefSays($record))
                    ->limit(80)
                    ->placeholder('-')
                    ->wrap(),
                TextColumn::make('portalShows')
                    ->label('Portal shows')
                    ->state(fn (SyncChange $record): ?string => ReviewItemText::portalShows($record))
                    ->limit(80)
                    ->placeholder('-')
                    ->wrap(),
                TextColumn::make('resolution')
                    ->label('Decision')
                    ->state(fn (SyncChange $record): string => $record->resolution?->label() ?? 'Waiting')
                    ->description(fn (SyncChange $record): ?string => ReviewItemText::decidedBy($record))
                    ->badge()
                    ->color(fn (SyncChange $record): string => $record->isOpen() ? 'warning' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('state')
                    ->label('Show')
                    ->options(['open' => 'Waiting for a decision', 'decided' => 'Decided'])
                    ->default('open')
                    ->query(function (Builder $query, array $data): void {
                        match ($data['value'] ?? null) {
                            'open' => $query->whereIn('status', SyncChangeStatus::OPEN),
                            'decided' => $query->where('status', SyncChangeStatus::Resolved->value),
                            default => null,
                        };
                    }),
                SelectFilter::make('kind')
                    ->label('What')
                    ->options([
                        SyncChangeKind::NewProject->value => SyncChangeKind::NewProject->label(),
                        SyncChangeKind::FieldChanged->value => SyncChangeKind::FieldChanged->label(),
                        SyncChangeKind::UnknownAgency->value => SyncChangeKind::UnknownAgency->label(),
                        SyncChangeKind::LeftFeed->value => SyncChangeKind::LeftFeed->label(),
                    ]),
            ])
            ->recordActions([
                ViewAction::make()->label('Details'),
                ReviewItemActions::acceptGef(),
                ReviewItemActions::keepOurs(),
                ReviewItemActions::confirmProject(),
                ReviewItemActions::linkAgency(),
                ReviewItemActions::addAgency(),
                ReviewItemActions::acknowledge(),
            ])
            ->toolbarActions([])
            // DC2: oldest first, so nothing waits forever.
            ->defaultSort('id');
    }

    public static function infolist(Schema $schema): Schema
    {
        $timezone = SyncRunResource::displayTimezone();

        return $schema->components([
            Section::make('Item')
                ->columns(2)
                ->schema([
                    TextEntry::make('kind')
                        ->label('What')
                        ->badge()
                        ->state(fn (SyncChange $record): string => ReviewItemText::what($record))
                        ->color(fn (SyncChange $record): string => ReviewItemText::color($record)),
                    TextEntry::make('project')
                        ->label('Project')
                        ->state(fn (SyncChange $record): string => ReviewItemText::project($record)),
                    TextEntry::make('created_at')
                        ->label('Found')
                        ->state(fn (SyncChange $record): string => "In run #{$record->sync_run_id}, ".$record->created_at?->setTimezone($timezone)->format('j M Y, H:i').' Nairobi time'),
                    TextEntry::make('gefPage')
                        ->label('On GEF’s website')
                        ->state(fn (SyncChange $record): ?string => self::gefPage($record->project))
                        ->url(fn (SyncChange $record): ?string => self::gefPage($record->project), shouldOpenInNewTab: true)
                        ->placeholder('-'),
                    TextEntry::make('note')
                        ->label('Why it waits')
                        ->placeholder('-')
                        ->columnSpanFull(),
                ]),
            Section::make('Values')
                ->columns(2)
                ->visible(fn (SyncChange $record): bool => $record->kind === SyncChangeKind::FieldChanged)
                ->schema([
                    TextEntry::make('field')
                        ->label('Field')
                        ->state(fn (SyncChange $record): ?string => ReviewItemText::field($record))
                        ->columnSpanFull(),
                    TextEntry::make('gefSays')
                        ->label('GEF now says')
                        ->state(fn (SyncChange $record): ?string => ReviewItemText::gefSays($record)),
                    TextEntry::make('gefSaid')
                        ->label('GEF said before')
                        ->state(fn (SyncChange $record): ?string => ReviewItemText::gefSaid($record)),
                    TextEntry::make('portalShows')
                        ->label('The portal shows')
                        ->state(fn (SyncChange $record): ?string => ReviewItemText::portalShows($record)),
                    TextEntry::make('correction')
                        ->label('Staff corrected it because')
                        ->state(fn (SyncChange $record): ?string => ReviewItemText::correction($record))
                        ->placeholder('Not corrected'),
                ]),
            Section::make('The project as GEF sent it')
                ->columns(2)
                ->visible(fn (SyncChange $record): bool => $record->kind === SyncChangeKind::NewProject)
                ->schema([
                    TextEntry::make('project.gef_title')->label('Title')->columnSpanFull(),
                    TextEntry::make('project.cycle.code')
                        ->label('Cycle')
                        ->formatStateUsing(fn (string $state, SyncChange $record): string => $record->project->cycle_is_derived ? "{$state} (derived from the approval date)" : $state)
                        ->placeholder('None'),
                    TextEntry::make('project.gef_approval_date')->label('Approval date')->date('j M Y')->placeholder('-'),
                    TextEntry::make('project.gef_stage')
                        ->label('Status')
                        ->state(fn (SyncChange $record): string => $record->project->gef_stage->label()),
                    TextEntry::make('project.gef_grant_usd')->label('GEF grant (USD)')->numeric(2)->placeholder('-'),
                    TextEntry::make('agencies')
                        ->label('Implementing agencies')
                        ->state(fn (SyncChange $record): string => $record->project->implementingAgencies
                            ->map(static fn (Agency $agency): string => $agency->code)->sort()->implode(', ') ?: 'None the portal knows')
                        ->columnSpanFull(),
                ]),
            Section::make('Agency')
                ->visible(fn (SyncChange $record): bool => $record->kind === SyncChangeKind::UnknownAgency)
                ->schema([
                    TextEntry::make('gefSays')
                        ->label('GEF names')
                        ->state(fn (SyncChange $record): ?string => ReviewItemText::gefSays($record)),
                ]),
            Section::make('Decision')
                ->columns(2)
                ->visible(fn (SyncChange $record): bool => $record->status === SyncChangeStatus::Resolved)
                ->schema([
                    TextEntry::make('resolution')
                        ->label('Decision')
                        ->state(fn (SyncChange $record): ?string => $record->resolution?->label()),
                    TextEntry::make('decidedBy')
                        ->label('By')
                        ->state(fn (SyncChange $record): string => ReviewItemText::decidedBy($record).', '.$record->resolved_at?->setTimezone($timezone)->format('j M Y, H:i')),
                    TextEntry::make('resolution_reason')
                        ->label('Reason')
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListReviewItems::route('/')];
    }

    /** The project's page on GEF's website, where clerks check it (DC2). */
    public static function gefPage(Project $project): ?string
    {
        return ctype_digit($project->gef_project_id)
            ? 'https://www.thegef.org/projects-operations/projects/'.$project->gef_project_id
            : null;
    }

    /**
     * Only items on projects the signed-in user reaches.
     *
     * @param  Builder<SyncChange>  $items
     * @return Builder<SyncChange>
     */
    private static function reachable(Builder $items): Builder
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User) {
            return $items->whereRaw('1 = 0');
        }

        return $items->whereHas('project', static function (Builder $projects) use ($user): void {
            /** @var Builder<Project> $projects */
            $projects->visibleTo($user);
        });
    }
}
