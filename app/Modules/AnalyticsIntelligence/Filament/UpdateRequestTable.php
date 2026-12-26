<?php

namespace App\Modules\AnalyticsIntelligence\Filament;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Models\UpdateRequest;
use App\Modules\AnalyticsIntelligence\UpdateRequests\UpdateRequestInput;
use App\Modules\AnalyticsIntelligence\UpdateRequests\UpdateRequests;
use App\Modules\MonitoringEvaluation\Filament\TrackingActions;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * The table of requests for an update (step 10d), the same on a project's
 * Update requests tab and on the Update requests page: open ones first,
 * soonest due, then the answered ones, newest first. Staff who may answer
 * mark an open one done here.
 */
final class UpdateRequestTable
{
    public const string OPEN = 'Open';

    public const string OVERDUE = 'Overdue';

    public const string DONE = 'Done';

    public static function configure(Table $table, bool $withProject): Table
    {
        $today = TrackingInput::today();

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['project:id,gef_project_id,gef_title', 'requestedBy:id,name', 'answeredBy:id,name'])
                ->reorder()
                ->orderByRaw('update_requests.answered_at is not null')
                ->orderByRaw('case when update_requests.answered_at is null then update_requests.due_on end')
                ->orderByDesc('update_requests.id'))
            ->defaultKeySort(false)
            ->columns(array_values(array_filter([
                $withProject ? TextColumn::make('project.gef_project_id')
                    ->label('Project')
                    ->formatStateUsing(fn (string $state): string => "GEF {$state}")
                    ->description(fn (UpdateRequest $record): string => Str::limit((string) $record->project->gef_title, 80))
                    ->wrap() : null,
                TextColumn::make('created_at')
                    ->label('Asked')
                    ->formatStateUsing(fn (UpdateRequest $record): string => RiskText::moment($record->created_at))
                    ->description(fn (UpdateRequest $record): string => "by {$record->requestedBy->name}"),
                TextColumn::make('message')
                    ->label('Request')
                    ->wrap(),
                TextColumn::make('due_on')
                    ->label('Due')
                    ->formatStateUsing(fn (string $state): string => TrackingInput::show($state)),
                TextColumn::make('status')
                    ->label('Status')
                    ->state(fn (UpdateRequest $record): string => self::status($record, $today))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        self::OVERDUE => 'danger',
                        self::OPEN => 'warning',
                        default => 'success',
                    }),
                TextColumn::make('answer')
                    ->label('What was updated')
                    ->description(fn (UpdateRequest $record): ?string => $record->isOpen()
                        ? null
                        : 'by '.($record->answeredBy->name ?? '').', '.RiskText::moment($record->answered_at))
                    ->placeholder('Not yet')
                    ->wrap(),
            ])))
            ->filters([
                SelectFilter::make('state')
                    ->label('Show')
                    ->options(['open' => 'Open', 'overdue' => 'Overdue', 'done' => 'Done'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'open' => $query->whereNull('update_requests.answered_at'),
                        'overdue' => $query->whereNull('update_requests.answered_at')->where('update_requests.due_on', '<', $today),
                        'done' => $query->whereNotNull('update_requests.answered_at'),
                        default => $query,
                    }),
            ])
            ->recordActions([self::markDoneAction()])
            ->toolbarActions([]);
    }

    public static function status(UpdateRequest $request, string $today): string
    {
        return match (true) {
            ! $request->isOpen() => self::DONE,
            $request->isOverdue($today) => self::OVERDUE,
            default => self::OPEN,
        };
    }

    private static function markDoneAction(): Action
    {
        return Action::make('markDone')
            ->label('Mark done')
            ->icon('heroicon-o-check')
            ->color('success')
            ->authorize(fn (UpdateRequest $record): bool => self::may('answer', $record))
            ->modalHeading('Mark the request done')
            ->modalDescription(fn (UpdateRequest $record): string => "{$record->requestedBy->name} asked on ".RiskText::moment($record->created_at)
                .', due '.TrackingInput::show($record->due_on).": {$record->message}")
            ->schema([
                Textarea::make('answer')
                    ->label('What you updated')
                    ->helperText('The approver who asked gets this in their bell and by email.')
                    ->required()
                    ->rows(4)
                    ->maxLength(UpdateRequestInput::MAX_TEXT_LENGTH),
            ])
            ->modalSubmitActionLabel('Mark done')
            ->action(fn (UpdateRequest $record, array $data, Action $action) => TrackingActions::attempt($action, 'Request marked done. The approver who asked will hear.',
                fn () => app(UpdateRequests::class)->markDone(TrackingActions::actor(), $record, TrackingActions::text($data['answer'] ?? null)),
            ));
    }

    public static function may(string $ability, mixed $arguments): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && Gate::forUser($user)->allows($ability, $arguments);
    }
}
