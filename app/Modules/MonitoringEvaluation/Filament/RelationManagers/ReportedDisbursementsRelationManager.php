<?php

namespace App\Modules\MonitoringEvaluation\Filament\RelationManagers;

use App\Modules\MonitoringEvaluation\Filament\DisbursementText;
use App\Modules\MonitoringEvaluation\Filament\TrackingActions;
use App\Modules\MonitoringEvaluation\Models\ReportedDisbursement;
use App\Modules\MonitoringEvaluation\Tracking\ReportedDisbursements;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\ProjectPortfolio\Models\GefDisbursement;
use App\Modules\ProjectPortfolio\Support\Usd;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What the agency says it has disbursed (AS2), newest first, beside GEF's own
 * payments by the same date. Staff who may change the project's tracking
 * data record and correct the figures.
 */
final class ReportedDisbursementsRelationManager extends RelationManager
{
    protected static string $relationship = 'reportedDisbursements';

    protected static ?string $title = 'Disbursement';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return TrackingActions::canView($ownerRecord);
    }

    public function table(Table $table): Table
    {
        $project = TrackingActions::project($this->getOwnerRecord());
        $grant = DisbursementText::grantCents($project);

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with('updatedBy:id,name')
                ->select('reported_disbursements.*')
                ->selectSub(GefDisbursement::query()
                    ->selectRaw('coalesce(sum(amount_usd), 0)')
                    ->whereColumn('gef_disbursements.project_id', 'reported_disbursements.project_id')
                    ->whereColumn('gef_disbursements.disbursed_on', '<=', 'reported_disbursements.as_of'), 'gef_by_then')
                ->reorder()
                ->orderByDesc('as_of'))
            ->defaultKeySort(false)
            ->heading('What the agency reports')
            ->description(DisbursementText::gefPayments($project).' The agency’s figures below are its totals by each date; they save at once, and the audit log keeps every change.')
            ->columns([
                TextColumn::make('as_of')->label('Disbursed by')->date('j M Y'),
                TextColumn::make('cumulative_usd')
                    ->label('Total the agency reports')
                    ->formatStateUsing(fn (mixed $state): string => Usd::show($state)),
                TextColumn::make('share')
                    ->label('Of the grant')
                    ->state(fn (ReportedDisbursement $record): ?string => Usd::share(Usd::cents((string) $record->cumulative_usd), $grant)),
                TextColumn::make('gef_by_then')
                    ->label('GEF’s payments by then')
                    ->formatStateUsing(fn (mixed $state): string => Usd::show($state)),
                TextColumn::make('note')->label('Note')->wrap()->limit(160),
                TextColumn::make('updatedBy.name')->label('Last changed by'),
            ])
            ->emptyStateHeading('No figures from the agency yet')
            ->emptyStateDescription('Staff who track this project record the total disbursed here, from the agency’s reports.')
            ->headerActions([$this->recordAction()])
            ->recordActions([$this->changeAction(), $this->removeAction()]);
    }

    private function recordAction(): Action
    {
        return Action::make('recordDisbursement')
            ->label('Record a figure')
            ->icon('heroicon-o-plus')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->modalHeading('Record how much has been disbursed')
            ->schema(self::fields())
            ->modalSubmitActionLabel('Record')
            ->action(fn (array $data, Action $action) => TrackingActions::attempt($action, 'Figure recorded.',
                fn () => app(ReportedDisbursements::class)->record(
                    TrackingActions::actor(),
                    TrackingActions::project($this->getOwnerRecord()),
                    $data['as_of'] ?? null,
                    (string) TrackingActions::text($data['cumulative_usd'] ?? null),
                    TrackingActions::text($data['note'] ?? null),
                ),
            ));
    }

    private function changeAction(): Action
    {
        return Action::make('changeDisbursement')
            ->label('Correct')
            ->icon('heroicon-o-pencil-square')
            ->color('gray')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->modalHeading('Correct the figure')
            ->fillForm(fn (ReportedDisbursement $record): array => [
                'as_of' => $record->as_of,
                'cumulative_usd' => (string) $record->cumulative_usd,
                'note' => $record->note,
            ])
            ->schema(self::fields())
            ->modalSubmitActionLabel('Save')
            ->action(fn (ReportedDisbursement $record, array $data, Action $action) => TrackingActions::attempt($action, 'Figure corrected.',
                fn () => app(ReportedDisbursements::class)->change(
                    TrackingActions::actor(),
                    $record,
                    $data['as_of'] ?? null,
                    (string) TrackingActions::text($data['cumulative_usd'] ?? null),
                    TrackingActions::text($data['note'] ?? null),
                ),
            ));
    }

    private function removeAction(): Action
    {
        return Action::make('removeDisbursement')
            ->label('Remove')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->requiresConfirmation()
            ->modalHeading('Remove this figure?')
            ->modalDescription('Only for a figure entered by mistake. The audit log keeps what it said.')
            ->modalSubmitActionLabel('Remove')
            ->action(fn (ReportedDisbursement $record, Action $action) => TrackingActions::attempt($action, 'Figure removed.',
                fn () => app(ReportedDisbursements::class)->remove(TrackingActions::actor(), $record),
            ));
    }

    /** @return list<DatePicker|TextInput|Textarea> */
    private static function fields(): array
    {
        return [
            DatePicker::make('as_of')
                ->label('Disbursed by')
                ->helperText('The date the total is for, such as the end of the quarter.')
                ->required()
                ->minDate(TrackingInput::EARLIEST_DATE)
                ->maxDate(TrackingInput::today()),
            TextInput::make('cumulative_usd')
                ->label('Total disbursed by then (USD)')
                ->helperText('Everything disbursed since the project began, not only since the last figure. Commas are fine.')
                ->required()
                ->maxLength(24)
                ->regex('/^\s*[0-9][0-9, ]*(\.[0-9]{1,2})?\s*$/'),
            Textarea::make('note')
                ->label('Note (optional)')
                ->helperText('Where the figure comes from, such as the agency’s financial report for Q3 2026.')
                ->rows(2)
                ->maxLength(TrackingInput::MAX_NOTE_LENGTH),
        ];
    }
}
