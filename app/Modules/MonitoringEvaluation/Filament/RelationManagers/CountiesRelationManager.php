<?php

namespace App\Modules\MonitoringEvaluation\Filament\RelationManagers;

use App\Modules\MonitoringEvaluation\Filament\TrackingActions;
use App\Modules\MonitoringEvaluation\Tracking\ProjectCounties;
use App\Modules\ProjectPortfolio\Models\County;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Models\ProjectLocation;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The counties the project works in, as staff chose them. GEF's files give
 * places with coordinates but no county, so the table lists them as a
 * guide. Staff who may change tracking data choose the counties.
 */
final class CountiesRelationManager extends RelationManager
{
    /** How many of GEF's places the description lists before saying how many more there are. */
    private const int PLACES_SHOWN = 12;

    protected static string $relationship = 'counties';

    protected static ?string $title = 'Counties';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return TrackingActions::canView($ownerRecord);
    }

    public function table(Table $table): Table
    {
        $project = TrackingActions::project($this->getOwnerRecord());

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->reorder()->orderBy('counties.name'))
            ->defaultKeySort(false)
            ->heading('Counties')
            ->description(self::places($project))
            ->columns([
                TextColumn::make('name')->label('County'),
                TextColumn::make('code')->label('County code'),
            ])
            ->paginated(false)
            ->emptyStateHeading('No counties chosen yet')
            ->emptyStateDescription('Staff who track this project choose the counties it works in.')
            ->headerActions([$this->chooseAction()]);
    }

    private function chooseAction(): Action
    {
        return Action::make('chooseCounties')
            ->label('Choose counties')
            ->icon('heroicon-o-map-pin')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->modalHeading('Choose the counties the project works in')
            ->fillForm(fn (): array => [
                'counties' => TrackingActions::project($this->getOwnerRecord())->counties()->pluck('counties.id')->all(),
            ])
            ->schema([
                Select::make('counties')
                    ->label('Counties')
                    ->helperText('Every county the project works in. Remove one to take it off.')
                    ->multiple()
                    ->searchable()
                    ->options(fn (): array => County::choices()),
            ])
            ->modalSubmitActionLabel('Save')
            ->action(fn (array $data, Action $action) => TrackingActions::attempt($action, 'Counties saved.',
                fn () => app(ProjectCounties::class)->choose(
                    TrackingActions::actor(),
                    TrackingActions::project($this->getOwnerRecord()),
                    is_array($data['counties'] ?? null) ? $data['counties'] : [],
                ),
            ));
    }

    /** "GEF’s files list 3 places for this project, as a guide: Nairobi (-1.283330, 36.816670), …" */
    private static function places(Project $project): string
    {
        $places = $project->locations()->orderBy('name')->get(['name', 'latitude', 'longitude']);

        if ($places->isEmpty()) {
            return 'GEF’s files list no places for this project.';
        }

        $shown = $places->take(self::PLACES_SHOWN)
            ->map(static fn (ProjectLocation $place): string => $place->latitude === null || $place->longitude === null
                ? $place->name
                : "{$place->name} ({$place->latitude}, {$place->longitude})")
            ->implode('; ');
        $more = $places->count() - self::PLACES_SHOWN;

        return sprintf(
            'GEF’s files give places, not counties. They list %d %s for this project: %s%s.',
            $places->count(),
            $places->count() === 1 ? 'place' : 'places',
            $shown,
            $more > 0 ? "; and {$more} more" : '',
        );
    }
}
