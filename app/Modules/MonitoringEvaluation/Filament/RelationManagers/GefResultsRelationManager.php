<?php

namespace App\Modules\MonitoringEvaluation\Filament\RelationManagers;

use App\Modules\MonitoringEvaluation\Filament\DisbursementText;
use App\Modules\MonitoringEvaluation\Filament\ResultsForm;
use App\Modules\MonitoringEvaluation\Filament\TrackingActions;
use App\Modules\MonitoringEvaluation\Tracking\Indicators;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\ProjectPortfolio\Models\GefResult;
use App\Modules\ProjectPortfolio\Support\Quantity;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * The results GEF lists for the project, as its files give them: read only,
 * and kept up to date by the sync. Staff who may change tracking data track
 * one, which adds it to the project's indicators with GEF's values, to
 * record the agency's own figures against it.
 */
final class GefResultsRelationManager extends RelationManager
{
    protected static string $relationship = 'gefResults';

    protected static ?string $title = 'GEF’s results';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return TrackingActions::canView($ownerRecord);
    }

    public function table(Table $table): Table
    {
        $project = TrackingActions::project($this->getOwnerRecord());

        return $table
            ->defaultKeySort(false)
            ->heading('GEF’s results')
            ->description('As GEF’s files list them'.($project->gef_source_as_of === null ? '' : ' (GEF data as of '.$project->gef_source_as_of->format('j M Y').')')
                .'. To record the agency’s figures against one, track it: it joins the indicators above with GEF’s target, which can be corrected there.'
                .DisbursementText::regionalNote($project))
            ->columns([
                TextColumn::make('indicator')->label('Indicator')->wrap(),
                TextColumn::make('unit')->label('Unit')->placeholder('-'),
                TextColumn::make('period')
                    ->label('Period')
                    ->state(fn (GefResult $record): ?string => self::period($record))
                    ->placeholder('-'),
                TextColumn::make('target')
                    ->label('Target')
                    ->formatStateUsing(fn (mixed $state): string => Quantity::show($state))
                    ->placeholder('-'),
                TextColumn::make('actual')
                    ->label('GEF’s actual')
                    ->formatStateUsing(fn (mixed $state): string => Quantity::show($state))
                    ->placeholder('-'),
                TextColumn::make('tracked')
                    ->label('')
                    ->state(fn (GefResult $record): ?string => $this->isTracked($record) ? 'Tracked' : null)
                    ->badge()
                    ->color('success'),
            ])
            ->paginated(false)
            ->emptyStateHeading('No results from GEF')
            ->emptyStateDescription('GEF lists results only for its newer projects. Add this project’s own indicators above.')
            ->recordActions([$this->trackAction()]);
    }

    private function trackAction(): Action
    {
        return Action::make('trackGefResult')
            ->label('Track')
            ->icon('heroicon-o-plus')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->hidden(fn (GefResult $record): bool => $this->isTracked($record))
            ->modalHeading('Track this result')
            ->modalDescription('It joins the project’s indicators with GEF’s values. Check them, then record the agency’s figures against it.')
            ->fillForm(fn (GefResult $record): array => [
                'name' => $record->indicator,
                'unit' => $record->unit,
                'baseline' => null,
                'target' => ResultsForm::number($record->target),
                'target_date' => $record->period_end,
            ])
            ->schema(ResultsForm::indicatorFields())
            ->modalSubmitActionLabel('Track')
            ->action(fn (array $data, Action $action) => TrackingActions::attempt($action, 'Indicator added.',
                fn () => app(Indicators::class)->add(
                    TrackingActions::actor(),
                    TrackingActions::project($this->getOwnerRecord()),
                    TrackingActions::text($data['name'] ?? null),
                    TrackingActions::text($data['unit'] ?? null),
                    TrackingActions::text($data['baseline'] ?? null),
                    TrackingActions::text($data['target'] ?? null),
                    $data['target_date'] ?? null,
                ),
            ));
    }

    /** Whether the project has an indicator of the same name, as the indicators' own rule compares names. */
    private function isTracked(GefResult $result): bool
    {
        return TrackingActions::project($this->getOwnerRecord())
            ->indicators()
            ->whereRaw('lower(name) = lower(?)', [$result->indicator])
            ->exists();
    }

    /** "1 Jul 2023 to 31 Dec 2027", or the end alone; null when GEF gives neither. */
    private static function period(GefResult $result): ?string
    {
        if ($result->period_start === null && $result->period_end === null) {
            return null;
        }

        if ($result->period_start === null) {
            return 'to '.TrackingInput::show($result->period_end);
        }

        return TrackingInput::show($result->period_start).($result->period_end === null ? ' onwards' : ' to '.TrackingInput::show($result->period_end));
    }
}
