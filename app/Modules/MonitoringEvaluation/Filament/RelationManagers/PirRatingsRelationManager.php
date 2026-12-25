<?php

namespace App\Modules\MonitoringEvaluation\Filament\RelationManagers;

use App\Modules\MonitoringEvaluation\Enums\PerformanceRating;
use App\Modules\MonitoringEvaluation\Enums\RiskRating;
use App\Modules\MonitoringEvaluation\Filament\TrackingActions;
use App\Modules\MonitoringEvaluation\Models\PirRating;
use App\Modules\MonitoringEvaluation\Tracking\PirRatings;
use App\Modules\MonitoringEvaluation\Tracking\PirYear;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\MonitoringEvaluation\Tracking\TrackingRefused;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The ratings in each year's Project Implementation Report (AS3), newest
 * first. Staff who may change the project's tracking data record and correct
 * them.
 */
final class PirRatingsRelationManager extends RelationManager
{
    protected static string $relationship = 'pirRatings';

    protected static ?string $title = 'PIR ratings';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return TrackingActions::canView($ownerRecord);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('updatedBy:id,name')->reorder()->orderByDesc('pir_year'))
            ->defaultKeySort(false)
            ->description('The ratings in each year’s Project Implementation Report, on GEF’s scales. A PIR year runs from 1 July to 30 June. They save at once, and the audit log keeps every change.')
            ->columns([
                TextColumn::make('pir_year')->label('PIR year')->formatStateUsing(fn (int $state): string => PirYear::label($state)),
                self::ratingColumn('objective_rating', 'Development objective'),
                self::ratingColumn('progress_rating', 'Implementation progress'),
                TextColumn::make('risk_rating')
                    ->label('Risk')
                    ->badge()
                    ->formatStateUsing(fn (RiskRating $state): string => $state->label())
                    ->color(fn (RiskRating $state): string => $state->color()),
                TextColumn::make('note')->label('Note')->wrap()->limit(160),
                TextColumn::make('updatedBy.name')->label('Last changed by'),
            ])
            ->emptyStateHeading('No PIR ratings yet')
            ->emptyStateDescription('Staff who track this project record each year’s ratings here, from the agency’s Project Implementation Report.')
            ->headerActions([$this->recordAction()])
            ->recordActions([$this->changeAction(), $this->removeAction()]);
    }

    private function recordAction(): Action
    {
        return Action::make('recordRatings')
            ->label('Record ratings')
            ->icon('heroicon-o-plus')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->modalHeading('Record a year’s PIR ratings')
            ->schema([
                Select::make('pir_year')
                    ->label('PIR year')
                    ->options(fn (): array => $this->yearChoices())
                    ->required(),
                ...self::ratingFields(),
            ])
            ->modalSubmitActionLabel('Record')
            ->action(fn (array $data, Action $action) => TrackingActions::attempt($action, 'Ratings recorded.',
                fn () => app(PirRatings::class)->record(
                    TrackingActions::actor(),
                    TrackingActions::project($this->getOwnerRecord()),
                    is_numeric($data['pir_year'] ?? null) ? (int) $data['pir_year'] : 0,
                    self::performance($data['objective_rating'] ?? null),
                    self::performance($data['progress_rating'] ?? null),
                    self::risk($data['risk_rating'] ?? null),
                    TrackingActions::text($data['note'] ?? null),
                ),
            ));
    }

    private function changeAction(): Action
    {
        return Action::make('changeRatings')
            ->label('Correct')
            ->icon('heroicon-o-pencil-square')
            ->color('gray')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->modalHeading(fn (PirRating $record): string => 'Correct the ratings for '.$record->yearLabel())
            ->fillForm(fn (PirRating $record): array => [
                'objective_rating' => $record->objective_rating->value,
                'progress_rating' => $record->progress_rating->value,
                'risk_rating' => $record->risk_rating->value,
                'note' => $record->note,
            ])
            ->schema(self::ratingFields())
            ->modalSubmitActionLabel('Save')
            ->action(fn (PirRating $record, array $data, Action $action) => TrackingActions::attempt($action, 'Ratings corrected.',
                fn () => app(PirRatings::class)->change(
                    TrackingActions::actor(),
                    $record,
                    self::performance($data['objective_rating'] ?? null),
                    self::performance($data['progress_rating'] ?? null),
                    self::risk($data['risk_rating'] ?? null),
                    TrackingActions::text($data['note'] ?? null),
                ),
            ));
    }

    private function removeAction(): Action
    {
        return Action::make('removeRatings')
            ->label('Remove')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->requiresConfirmation()
            ->modalHeading(fn (PirRating $record): string => 'Remove the ratings for '.$record->yearLabel().'?')
            ->modalDescription('Only for ratings entered by mistake, or for the wrong year. The audit log keeps what they said.')
            ->modalSubmitActionLabel('Remove')
            ->action(fn (PirRating $record, Action $action) => TrackingActions::attempt($action, 'Ratings removed.',
                fn () => app(PirRatings::class)->remove(TrackingActions::actor(), $record),
            ));
    }

    /**
     * The PIR years that have ended and have no ratings yet, from the year
     * GEF approved the project.
     *
     * @return array<int, string>
     */
    private function yearChoices(): array
    {
        $project = TrackingActions::project($this->getOwnerRecord());
        /** @var list<int> $taken */
        $taken = $project->pirRatings()->pluck('pir_year')->map(static fn (mixed $year): int => (int) $year)->all();

        return PirYear::choices(TrackingInput::today(), $taken, $project->gef_approval_date?->year);
    }

    /** @throws TrackingRefused when the form sent a value not on the scale */
    private static function performance(mixed $value): PerformanceRating
    {
        return PerformanceRating::tryFrom(is_string($value) ? $value : '')
            ?? throw new TrackingRefused('Choose each rating from the list. Nothing was changed.');
    }

    /** @throws TrackingRefused when the form sent a value not on the scale */
    private static function risk(mixed $value): RiskRating
    {
        return RiskRating::tryFrom(is_string($value) ? $value : '')
            ?? throw new TrackingRefused('Choose the risk from the list. Nothing was changed.');
    }

    private static function ratingColumn(string $name, string $label): TextColumn
    {
        return TextColumn::make($name)
            ->label($label)
            ->badge()
            ->formatStateUsing(fn (PerformanceRating $state): string => $state->label())
            ->color(fn (PerformanceRating $state): string => $state->color());
    }

    /** @return list<Select|Textarea> */
    private static function ratingFields(): array
    {
        return [
            Select::make('objective_rating')->label('Development objective')->options(PerformanceRating::options())->required(),
            Select::make('progress_rating')->label('Implementation progress')->options(PerformanceRating::options())->required(),
            Select::make('risk_rating')->label('Risk')->options(RiskRating::options())->required(),
            Textarea::make('note')
                ->label('Note (optional)')
                ->rows(2)
                ->maxLength(TrackingInput::MAX_NOTE_LENGTH),
        ];
    }
}
