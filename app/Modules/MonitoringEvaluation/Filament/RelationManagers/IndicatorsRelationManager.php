<?php

namespace App\Modules\MonitoringEvaluation\Filament\RelationManagers;

use App\Modules\MonitoringEvaluation\Filament\ResultsForm;
use App\Modules\MonitoringEvaluation\Filament\TrackingActions;
use App\Modules\MonitoringEvaluation\Models\Indicator;
use App\Modules\MonitoringEvaluation\Tracking\IndicatorFigures;
use App\Modules\MonitoringEvaluation\Tracking\Indicators;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\ProjectPortfolio\Support\Quantity;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What the project measures (M07-005), in the order staff added them, with
 * the latest figure the agency reports and how far it has come towards the
 * target. An indicator without a target, or without a figure, is flagged.
 * Staff who may change the project's tracking data add, correct and remove
 * indicators and record figures.
 */
final class IndicatorsRelationManager extends RelationManager
{
    protected static string $relationship = 'indicators';

    protected static ?string $title = 'Indicators';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return TrackingActions::canView($ownerRecord);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['latestFigure', 'updatedBy:id,name'])->reorder()->orderBy('id'))
            ->defaultKeySort(false)
            ->heading('Indicators')
            ->description('What the project measures, with the latest figure the agency reports. A missing target or figure is flagged. Changes save at once, without approval; the audit log keeps every change.')
            ->columns([
                TextColumn::make('name')->label('Indicator')->wrap(),
                TextColumn::make('unit')->label('Unit'),
                TextColumn::make('baseline')
                    ->label('Baseline')
                    ->formatStateUsing(fn (mixed $state): string => Quantity::show($state))
                    ->placeholder('-'),
                TextColumn::make('target')
                    ->label('Target')
                    ->formatStateUsing(fn (mixed $state): string => Quantity::show($state))
                    ->description(fn (Indicator $record): ?string => $record->target_date === null ? null : 'by '.TrackingInput::show($record->target_date))
                    ->placeholder('-'),
                TextColumn::make('latest')
                    ->label('Latest figure')
                    ->state(fn (Indicator $record): ?string => $record->latestFigure === null ? null : Quantity::show($record->latestFigure->value))
                    ->description(fn (Indicator $record): ?string => $record->latestFigure === null ? null : 'on '.TrackingInput::show($record->latestFigure->as_of))
                    ->placeholder('-'),
                TextColumn::make('progress')
                    ->label('Towards the target')
                    ->state(fn (Indicator $record): ?string => $record->progress($record->latestFigure?->value))
                    ->placeholder('-'),
                TextColumn::make('gaps')
                    ->label('')
                    ->state(fn (Indicator $record): array => $record->gaps($record->latestFigure))
                    ->badge()
                    ->color('warning'),
                TextColumn::make('updatedBy.name')->label('Last changed by'),
            ])
            ->emptyStateHeading('No indicators yet')
            ->emptyStateDescription('Staff who track this project add what it measures here, or track one of GEF’s results below.')
            ->headerActions([$this->addAction()])
            ->recordActions([$this->recordFigureAction(), $this->editAction(), $this->removeAction()]);
    }

    private function addAction(): Action
    {
        return Action::make('addIndicator')
            ->label('Add indicator')
            ->icon('heroicon-o-plus')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->modalHeading('Add an indicator')
            ->schema(ResultsForm::indicatorFields())
            ->modalSubmitActionLabel('Add')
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

    private function recordFigureAction(): Action
    {
        return Action::make('recordFigure')
            ->label('Record a figure')
            ->icon('heroicon-o-plus-circle')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->modalHeading(fn (Indicator $record): string => 'Record a figure for “'.$record->name.'”')
            ->schema(fn (Indicator $record): array => ResultsForm::figureFields($record->unit))
            ->modalSubmitActionLabel('Record')
            ->action(fn (Indicator $record, array $data, Action $action) => TrackingActions::attempt($action, 'Figure recorded.',
                fn () => app(IndicatorFigures::class)->record(
                    TrackingActions::actor(),
                    $record,
                    $data['as_of'] ?? null,
                    TrackingActions::text($data['value'] ?? null),
                    TrackingActions::text($data['note'] ?? null),
                ),
            ));
    }

    private function editAction(): Action
    {
        return Action::make('editIndicator')
            ->label('Correct')
            ->icon('heroicon-o-pencil-square')
            ->color('gray')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->modalHeading('Correct the indicator')
            ->fillForm(fn (Indicator $record): array => ResultsForm::indicatorValues($record))
            ->schema(ResultsForm::indicatorFields())
            ->modalSubmitActionLabel('Save')
            ->action(fn (Indicator $record, array $data, Action $action) => TrackingActions::attempt($action, 'Indicator corrected.',
                fn () => app(Indicators::class)->edit(
                    TrackingActions::actor(),
                    $record,
                    TrackingActions::text($data['name'] ?? null),
                    TrackingActions::text($data['unit'] ?? null),
                    TrackingActions::text($data['baseline'] ?? null),
                    TrackingActions::text($data['target'] ?? null),
                    $data['target_date'] ?? null,
                ),
            ));
    }

    private function removeAction(): Action
    {
        return Action::make('removeIndicator')
            ->label('Remove')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->requiresConfirmation()
            ->modalHeading('Remove this indicator?')
            ->modalDescription(fn (Indicator $record): string => self::removalNote($record->figures()->count()))
            ->modalSubmitActionLabel('Remove')
            ->action(fn (Indicator $record, Action $action) => TrackingActions::attempt($action, 'Indicator removed.',
                fn () => app(Indicators::class)->remove(TrackingActions::actor(), $record),
            ));
    }

    private static function removalNote(int $figures): string
    {
        $with = match ($figures) {
            0 => '',
            1 => ' Its figure goes with it.',
            default => " Its {$figures} figures go with it.",
        };

        return 'Only for an indicator added by mistake.'.$with.' The audit log keeps what they said.';
    }
}
