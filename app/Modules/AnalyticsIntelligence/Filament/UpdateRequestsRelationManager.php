<?php

namespace App\Modules\AnalyticsIntelligence\Filament;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\UpdateRequests\UpdateRequestInput;
use App\Modules\AnalyticsIntelligence\UpdateRequests\UpdateRequestRecipients;
use App\Modules\AnalyticsIntelligence\UpdateRequests\UpdateRequests;
use App\Modules\MonitoringEvaluation\Filament\TrackingActions;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\ProjectPortfolio\Models\Project;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * A project's requests for an update (step 10d), in a tab on its page. An
 * approver asks its agency staff for an update while the project has open
 * risk flags; the staff mark the request done here or on the Update
 * requests page. Shown to those who may send or answer one on the project.
 */
final class UpdateRequestsRelationManager extends RelationManager
{
    protected static string $relationship = 'updateRequests';

    protected static ?string $title = 'Update requests';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User
            && $ownerRecord instanceof Project
            && Gate::forUser($user)->any(['requestUpdate', 'answerUpdateRequest'], $ownerRecord);
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $open = $ownerRecord instanceof Project ? $ownerRecord->updateRequests()->open()->count() : 0;

        return $open === 0 ? null : (string) $open;
    }

    public static function getBadgeColor(Model $ownerRecord, string $pageClass): string
    {
        return 'warning';
    }

    public function table(Table $table): Table
    {
        $whyNot = $this->maySend() ? $this->whyNot() : null;

        return UpdateRequestTable::configure($table, withProject: false)
            ->heading('Update requests')
            ->description(trim('An approver asks the agency staff who reach this project for an update by a due date. One of them marks it done, saying what they updated, and the approver hears back. Requests can’t be changed or deleted. '.($whyNot ?? '')))
            ->headerActions([$this->requestAction()])
            ->emptyStateHeading('No requests yet')
            ->emptyStateDescription('Nobody has asked for an update on this project.');
    }

    private function requestAction(): Action
    {
        return Action::make('requestUpdate')
            ->label('Request update')
            ->icon('heroicon-o-paper-airplane')
            ->authorize(fn (): bool => $this->maySend())
            ->disabled(fn (): bool => $this->whyNot() !== null)
            ->tooltip(fn (): ?string => $this->whyNot())
            ->modalHeading('Ask for an update')
            ->modalDescription(fn (): string => 'It goes to '.$this->recipientNames().', the agency staff who reach this project, in their bell and by email.')
            ->fillForm(fn (): array => [
                'message' => app(UpdateRequests::class)->suggestedMessage($this->project()),
                'due_on' => UpdateRequestInput::defaultDueOn(TrackingInput::today()),
            ])
            ->schema([
                Textarea::make('message')
                    ->label('What you need')
                    ->required()
                    ->rows(6)
                    ->maxLength(UpdateRequestInput::MAX_TEXT_LENGTH),
                DatePicker::make('due_on')
                    ->label('Due by')
                    ->helperText(UpdateRequestInput::DEFAULT_DUE_DAYS.' days from today unless you change it.')
                    ->required()
                    ->minDate(fn (): string => UpdateRequestInput::earliestDueOn(TrackingInput::today()))
                    ->maxDate(fn (): string => UpdateRequestInput::latestDueOn(TrackingInput::today())),
            ])
            ->modalSubmitActionLabel('Send')
            ->action(fn (array $data, Action $action) => TrackingActions::attempt($action, 'Request sent.',
                fn () => app(UpdateRequests::class)->send(TrackingActions::actor(), $this->project(), TrackingActions::text($data['message'] ?? null), $data['due_on'] ?? null),
            ));
    }

    private function maySend(): bool
    {
        return UpdateRequestTable::may('requestUpdate', $this->getOwnerRecord());
    }

    private function whyNot(): ?string
    {
        return app(UpdateRequests::class)->whyCannotSend($this->project());
    }

    private function recipientNames(): string
    {
        $names = app(UpdateRequestRecipients::class)->agencyStaff($this->project())->pluck('name')->all();

        return match (count($names)) {
            0 => 'nobody',
            1 => $names[0],
            default => implode(', ', array_slice($names, 0, -1)).' and '.end($names),
        };
    }

    private function project(): Project
    {
        return TrackingActions::project($this->getOwnerRecord());
    }
}
