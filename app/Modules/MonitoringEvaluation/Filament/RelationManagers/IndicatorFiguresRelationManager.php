<?php

namespace App\Modules\MonitoringEvaluation\Filament\RelationManagers;

use App\Modules\MonitoringEvaluation\Filament\ResultsForm;
use App\Modules\MonitoringEvaluation\Filament\TrackingActions;
use App\Modules\MonitoringEvaluation\Models\IndicatorFigure;
use App\Modules\MonitoringEvaluation\Tracking\IndicatorFigures;
use App\Modules\ProjectPortfolio\Support\Quantity;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Every figure the agency has reported for the project's indicators, newest
 * first, with where it comes from (M07-011). Figures are recorded from the
 * indicators table; here staff who may change tracking data correct or
 * remove them.
 */
final class IndicatorFiguresRelationManager extends RelationManager
{
    protected static string $relationship = 'indicatorFigures';

    protected static ?string $title = 'Figures';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return TrackingActions::canView($ownerRecord);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['indicator', 'updatedBy:id,name'])
                ->reorder()
                ->orderByDesc('as_of')
                ->orderBy('indicator_id'))
            ->defaultKeySort(false)
            ->heading('Figures the agency reports')
            ->description('Each indicator’s actual on a date, with where it comes from. Record a figure from the indicators above.')
            ->columns([
                TextColumn::make('indicator.name')->label('Indicator')->wrap(),
                TextColumn::make('as_of')->label('Date')->date('j M Y'),
                TextColumn::make('value')
                    ->label('Figure')
                    ->formatStateUsing(fn (IndicatorFigure $record): string => Quantity::withUnit($record->value, $record->indicator->unit)),
                TextColumn::make('progress')
                    ->label('Towards the target')
                    ->state(fn (IndicatorFigure $record): ?string => $record->indicator->progress($record->value))
                    ->placeholder('-'),
                TextColumn::make('note')->label('Where it comes from')->wrap()->limit(160),
                TextColumn::make('updatedBy.name')->label('Last changed by'),
            ])
            ->emptyStateHeading('No figures yet')
            ->emptyStateDescription('Record the agency’s figures from the indicators above.')
            ->recordActions([$this->changeAction(), $this->removeAction()]);
    }

    private function changeAction(): Action
    {
        return Action::make('changeFigure')
            ->label('Correct')
            ->icon('heroicon-o-pencil-square')
            ->color('gray')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->modalHeading(fn (IndicatorFigure $record): string => 'Correct the figure for “'.$record->indicator->name.'”')
            ->fillForm(fn (IndicatorFigure $record): array => ResultsForm::figureValues($record))
            ->schema(fn (IndicatorFigure $record): array => ResultsForm::figureFields($record->indicator->unit))
            ->modalSubmitActionLabel('Save')
            ->action(fn (IndicatorFigure $record, array $data, Action $action) => TrackingActions::attempt($action, 'Figure corrected.',
                fn () => app(IndicatorFigures::class)->change(
                    TrackingActions::actor(),
                    $record,
                    $data['as_of'] ?? null,
                    TrackingActions::text($data['value'] ?? null),
                    TrackingActions::text($data['note'] ?? null),
                ),
            ));
    }

    private function removeAction(): Action
    {
        return Action::make('removeFigure')
            ->label('Remove')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->requiresConfirmation()
            ->modalHeading('Remove this figure?')
            ->modalDescription('Only for a figure entered by mistake. The audit log keeps what it said.')
            ->modalSubmitActionLabel('Remove')
            ->action(fn (IndicatorFigure $record, Action $action) => TrackingActions::attempt($action, 'Figure removed.',
                fn () => app(IndicatorFigures::class)->remove(TrackingActions::actor(), $record),
            ));
    }
}
