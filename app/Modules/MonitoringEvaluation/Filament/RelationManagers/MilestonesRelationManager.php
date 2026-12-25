<?php

namespace App\Modules\MonitoringEvaluation\Filament\RelationManagers;

use App\Modules\MonitoringEvaluation\Enums\MilestoneStatus;
use App\Modules\MonitoringEvaluation\Filament\TrackingActions;
use App\Modules\MonitoringEvaluation\Models\Milestone;
use App\Modules\MonitoringEvaluation\Tracking\Milestones;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\MonitoringEvaluation\Tracking\TrackingRefused;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The project's milestones (AS2), on its page in the Projects screen. Staff
 * who may change its tracking data add them and keep them up to date; the
 * others who reach the project read them.
 */
final class MilestonesRelationManager extends RelationManager
{
    protected static string $relationship = 'milestones';

    protected static ?string $title = 'Milestones';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return TrackingActions::canView($ownerRecord);
    }

    public function table(Table $table): Table
    {
        $today = TrackingInput::today();

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('updatedBy:id,name')->reorder()->orderByRaw('coalesce(revised_on, planned_on)')->orderBy('id'))
            ->defaultKeySort(false)
            ->description('Saved at once, without approval; the audit log keeps every change. A delay keeps the planned date and adds the new one.')
            ->columns([
                TextColumn::make('title')->label('Milestone')->wrap(),
                TextColumn::make('planned_on')->label('Planned')->date('j M Y'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (MilestoneStatus $state): string => $state->label())
                    ->color(fn (MilestoneStatus $state): string => $state->color()),
                TextColumn::make('when')
                    ->label('Done on, or new date')
                    ->state(fn (Milestone $record): ?string => TrackingInput::show($record->completed_on ?? $record->revised_on) ?: null),
                TextColumn::make('late')
                    ->label('')
                    ->state(fn (Milestone $record): ?string => $record->isLate($today) ? 'Late' : null)
                    ->badge()
                    ->color('danger'),
                TextColumn::make('status_note')->label('Reason or note')->wrap()->limit(160),
                TextColumn::make('updatedBy.name')->label('Last changed by'),
            ])
            ->emptyStateHeading('No milestones yet')
            ->emptyStateDescription('Staff who track this project add its milestones here.')
            ->headerActions([$this->addAction()])
            ->recordActions([$this->statusAction(), $this->editAction(), $this->removeAction()]);
    }

    private function addAction(): Action
    {
        return Action::make('addMilestone')
            ->label('Add milestone')
            ->icon('heroicon-o-plus')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->modalHeading('Add a milestone')
            ->schema([self::titleField(), self::plannedField()])
            ->modalSubmitActionLabel('Add')
            ->action(fn (array $data, Action $action) => TrackingActions::attempt($action, 'Milestone added.',
                fn () => app(Milestones::class)->add(TrackingActions::actor(), TrackingActions::project($this->getOwnerRecord()), (string) TrackingActions::text($data['title'] ?? null), $data['planned_on'] ?? null),
            ));
    }

    private function statusAction(): Action
    {
        return Action::make('updateStatus')
            ->label('Update status')
            ->icon('heroicon-o-flag')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->modalHeading(fn (Milestone $record): string => $record->title)
            ->fillForm(fn (Milestone $record): array => [
                'status' => $record->status->value,
                'date' => $record->completed_on ?? $record->revised_on,
                'reason' => $record->status_note,
            ])
            ->schema([
                Select::make('status')
                    ->label('Status')
                    ->options(MilestoneStatus::options())
                    ->required()
                    ->live(),
                DatePicker::make('date')
                    ->label(fn (Get $get): string => $get('status') === MilestoneStatus::Done->value ? 'Date it was done' : 'New date')
                    ->helperText(fn (Get $get, Milestone $record): ?string => $get('status') === MilestoneStatus::Delayed->value
                        ? 'After the planned date, '.TrackingInput::show($record->planned_on).'.'
                        : null)
                    ->visible(fn (Get $get): bool => in_array($get('status'), [MilestoneStatus::Done->value, MilestoneStatus::Delayed->value], true))
                    ->required()
                    ->minDate(TrackingInput::EARLIEST_DATE)
                    ->maxDate(fn (Get $get): string => $get('status') === MilestoneStatus::Done->value ? TrackingInput::today() : TrackingInput::LATEST_DATE),
                Textarea::make('reason')
                    ->label(fn (Get $get): string => match ($get('status')) {
                        MilestoneStatus::Delayed->value => 'Why it is delayed',
                        MilestoneStatus::Cancelled->value => 'Why it is cancelled',
                        default => 'Note (optional)',
                    })
                    ->visible(fn (Get $get): bool => in_array($get('status'), [MilestoneStatus::Done->value, MilestoneStatus::Delayed->value, MilestoneStatus::Cancelled->value], true))
                    ->required(fn (Get $get): bool => in_array($get('status'), [MilestoneStatus::Delayed->value, MilestoneStatus::Cancelled->value], true))
                    ->rows(2)
                    ->maxLength(TrackingInput::MAX_NOTE_LENGTH),
            ])
            ->modalSubmitActionLabel('Save')
            ->action(fn (Milestone $record, array $data, Action $action) => TrackingActions::attempt($action, 'Milestone updated.',
                fn () => app(Milestones::class)->updateStatus(
                    TrackingActions::actor(),
                    $record,
                    MilestoneStatus::tryFrom((string) TrackingActions::text($data['status'] ?? null))
                        ?? throw new TrackingRefused('Choose the status from the list. Nothing was changed.'),
                    $data['date'] ?? null,
                    TrackingActions::text($data['reason'] ?? null),
                ),
            ));
    }

    private function editAction(): Action
    {
        return Action::make('editMilestone')
            ->label('Correct')
            ->icon('heroicon-o-pencil-square')
            ->color('gray')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->modalHeading('Correct the milestone')
            ->fillForm(fn (Milestone $record): array => ['title' => $record->title, 'planned_on' => $record->planned_on])
            ->schema([
                self::titleField(),
                self::plannedField()
                    ->disabled(fn (Milestone $record): bool => $record->status !== MilestoneStatus::Planned)
                    ->helperText(fn (Milestone $record): ?string => $record->status === MilestoneStatus::Planned
                        ? null
                        : 'The planned date stays as it was once a milestone is marked '.mb_strtolower($record->status->label()).'. To give it a new date, mark it delayed.'),
            ])
            ->modalSubmitActionLabel('Save')
            ->action(fn (Milestone $record, array $data, Action $action) => TrackingActions::attempt($action, 'Milestone corrected.',
                fn () => app(Milestones::class)->edit(TrackingActions::actor(), $record, (string) TrackingActions::text($data['title'] ?? null), $data['planned_on'] ?? $record->planned_on),
            ));
    }

    private function removeAction(): Action
    {
        return Action::make('removeMilestone')
            ->label('Remove')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->authorize(fn (): bool => TrackingActions::canChange($this->getOwnerRecord()))
            ->requiresConfirmation()
            ->modalHeading('Remove this milestone?')
            ->modalDescription('Only for a milestone entered by mistake. To drop a real one, mark it cancelled with a reason. The audit log keeps what it said.')
            ->modalSubmitActionLabel('Remove')
            ->action(fn (Milestone $record, Action $action) => TrackingActions::attempt($action, 'Milestone removed.',
                fn () => app(Milestones::class)->remove(TrackingActions::actor(), $record),
            ));
    }

    private static function titleField(): TextInput
    {
        return TextInput::make('title')
            ->label('Milestone')
            ->required()
            ->maxLength(TrackingInput::MAX_TITLE_LENGTH);
    }

    private static function plannedField(): DatePicker
    {
        return DatePicker::make('planned_on')
            ->label('Planned date')
            ->required()
            ->minDate(TrackingInput::EARLIEST_DATE)
            ->maxDate(TrackingInput::LATEST_DATE);
    }
}
