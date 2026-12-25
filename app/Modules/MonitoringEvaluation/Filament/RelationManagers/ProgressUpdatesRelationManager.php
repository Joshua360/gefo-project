<?php

namespace App\Modules\MonitoringEvaluation\Filament\RelationManagers;

use App\Modules\BusinessProcesses\Approvals\ApprovalRefused;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\ApprovalResource;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\MonitoringEvaluation\Enums\ProgressStatus;
use App\Modules\MonitoringEvaluation\Filament\ProgressUpdateForm;
use App\Modules\MonitoringEvaluation\Filament\TrackingActions;
use App\Modules\MonitoringEvaluation\Models\ProgressUpdate;
use App\Modules\MonitoringEvaluation\Progress\ProgressUpdateApproval;
use App\Modules\MonitoringEvaluation\Progress\ProgressUpdates;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunResource;
use App\Modules\ProjectPortfolio\Models\Project;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * The project's progress updates (step 9c), on its page in the Projects
 * screen: those approvers approved, with the one the public page shows.
 * Staff who track the project write one and send it to Approvals; an OFP
 * approver can take one off the public site at once, with a reason.
 * Whoever may see the project's internal page reads them.
 */
final class ProgressUpdatesRelationManager extends RelationManager
{
    protected static string $relationship = 'progressUpdates';

    protected static ?string $title = 'Progress updates';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return TrackingActions::canView($ownerRecord);
    }

    public function table(Table $table): Table
    {
        $timezone = SyncRunResource::displayTimezone();

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['approver:id,name', 'writer:id,name'])->reorder()->orderByDesc('period_end')->orderByDesc('id'))
            ->defaultKeySort(false)
            ->description('The public project page shows the approved update with the latest period under Progress, and its status as the project’s implementation status, while the project is published. Write one here, and an OFP approver checks it in Approvals.')
            ->columns([
                TextColumn::make('period')
                    ->label('Period')
                    ->state(fn (ProgressUpdate $record): string => $record->period()),
                TextColumn::make('status')
                    ->label('Implementation status')
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): string => $state instanceof ProgressStatus ? $state->label() : '')
                    ->color(fn (mixed $state): string => $state instanceof ProgressStatus ? $state->color() : 'gray')
                    ->placeholder('Not given'),
                TextColumn::make('summary')->label('Summary')->wrap()->limit(160),
                TextColumn::make('milestones')
                    ->label('Milestones reached')
                    ->listWithLineBreaks()
                    ->limitList(3)
                    ->placeholder('None'),
                TextColumn::make('public')
                    ->label('Public site')
                    ->badge()
                    ->state(fn (ProgressUpdate $record): string => $this->whereShown($record))
                    ->color(fn (string $state): string => match ($state) {
                        'Shown' => 'success',
                        'Taken off' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('approved_at')
                    ->label('Approved')
                    ->date('j M Y', $timezone)
                    ->description(fn (ProgressUpdate $record): string => 'by '.($record->approver->name ?? 'an approver')),
            ])
            ->emptyStateHeading('No progress updates yet')
            ->emptyStateDescription('Staff who track this project write one here. The public page shows it once an approver approves it.')
            ->headerActions([$this->writeAction(), $this->openApprovalAction()])
            ->recordActions([$this->readAction(), $this->takeOffAction()]);
    }

    private function writeAction(): Action
    {
        return Action::make('writeProgressUpdate')
            ->label('Write progress update')
            ->icon('heroicon-o-document-text')
            ->visible(fn (): bool => $this->project()->progressApproval === null
                && Gate::forUser(TrackingActions::actor())->allows('submit', [ApprovalItem::class, app(ProgressUpdateApproval::class), $this->project()]))
            ->modalHeading('Write a progress update')
            ->modalDescription('For the public project page. An OFP approver checks it in Approvals; once approved, the page shows it under Progress, in place of any update for an earlier period.')
            ->fillForm(fn (): array => app(ProgressUpdateForm::class)->fill($this->project(), []))
            ->schema(fn (): array => [
                ...app(ProgressUpdateForm::class)->components($this->project()),
                Textarea::make('note')
                    ->label('Note for the approver')
                    ->helperText('Optional. It goes to the item’s history and the audit log, not to the public site.')
                    ->rows(2)
                    ->maxLength(Approvals::MAX_TEXT_LENGTH),
            ])
            ->modalSubmitActionLabel('Send for approval')
            ->action(function (array $data, Action $action): void {
                try {
                    app(Approvals::class)->submit(
                        TrackingActions::actor(),
                        ProgressUpdateApproval::KEY,
                        $this->project(),
                        TrackingActions::text($data['note'] ?? null),
                        app(ProgressUpdateForm::class)->proposal($data),
                    );
                } catch (ApprovalRefused $refusal) {
                    Notification::make()->danger()->title($refusal->getMessage())->send();
                    $action->halt();

                    return;
                } finally {
                    $this->project()->unsetRelation('progressApproval');
                }

                Notification::make()->success()->title('Progress update sent. The public page shows it once an approver approves it.')->send();
            });
    }

    /** The update waiting in Approvals, or returned for changes. */
    private function openApprovalAction(): Action
    {
        return Action::make('openProgressApproval')
            ->label(fn (): string => $this->project()->progressApproval?->status === ApprovalStatus::Returned
                ? 'Progress update returned: open in Approvals'
                : 'Progress update waiting in Approvals')
            ->icon('heroicon-o-check-badge')
            ->color(fn (): string => $this->project()->progressApproval?->status === ApprovalStatus::Returned ? 'danger' : 'gray')
            ->visible(fn (): bool => $this->project()->progressApproval !== null
                && Gate::forUser(TrackingActions::actor())->allows('view', $this->project()->progressApproval))
            ->url(fn (): ?string => $this->project()->progressApproval === null
                ? null
                : ApprovalResource::getUrl('view', ['record' => $this->project()->progressApproval]));
    }

    /** The whole update, as approved. */
    private function readAction(): Action
    {
        $timezone = SyncRunResource::displayTimezone();

        return Action::make('readProgressUpdate')
            ->label('Read')
            ->icon('heroicon-o-eye')
            ->color('gray')
            ->modalHeading(fn (ProgressUpdate $record): string => "Progress update, {$record->period()}")
            ->schema([
                TextEntry::make('status')
                    ->label('Implementation status')
                    ->state(fn (ProgressUpdate $record): string => $record->status?->label() ?? 'Not given'),
                TextEntry::make('summary')
                    ->label('Summary')
                    ->state(fn (ProgressUpdate $record): string => $record->summary)
                    ->extraAttributes(['style' => 'white-space: pre-line']),
                TextEntry::make('milestones')
                    ->label('Milestones reached')
                    ->state(fn (ProgressUpdate $record): array => $record->milestones)
                    ->listWithLineBreaks()
                    ->bulleted()
                    ->placeholder('None'),
                TextEntry::make('approval')
                    ->label('Approved')
                    ->state(fn (ProgressUpdate $record): string => ($record->approver->name ?? 'An approver').', '
                        .$record->approved_at->setTimezone($timezone)->format('j M Y, H:i')
                        .'. Written by '.($record->writer->name ?? 'a member of staff').'.'),
                TextEntry::make('takenOff')
                    ->label('Taken off the public site')
                    ->visible(fn (ProgressUpdate $record): bool => ! $record->isOnPublicSite())
                    ->state(fn (ProgressUpdate $record): string => ($record->takenOffBy->name ?? 'An approver').', '
                        .$record->taken_off_at?->setTimezone($timezone)->format('j M Y, H:i').': '.$record->taken_off_reason),
            ])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close');
    }

    /**
     * Immediate, as unpublishing a project is: it only removes public data,
     * and may be urgent. For those who may take the project off the public
     * site (ProjectPolicy::unpublish).
     */
    private function takeOffAction(): Action
    {
        return Action::make('takeOffProgressUpdate')
            ->label('Take off the public site')
            ->icon('heroicon-o-eye-slash')
            ->color('danger')
            ->visible(fn (ProgressUpdate $record): bool => $record->isOnPublicSite()
                && Gate::forUser(TrackingActions::actor())->allows('unpublish', $this->project()))
            ->modalHeading(fn (ProgressUpdate $record): string => "Take the update for {$record->period()} off the public site?")
            ->modalDescription('The public page stops showing it at once, and shows the latest update left, if any. It stays here, marked taken off. To say something else, write a new update.')
            ->schema([
                Textarea::make('reason')
                    ->label('Reason')
                    ->helperText('Required. It goes to the audit log.')
                    ->required()
                    ->rows(2)
                    ->maxLength(ProgressUpdates::MAX_REASON_LENGTH),
            ])
            ->modalSubmitActionLabel('Take it off')
            ->action(fn (ProgressUpdate $record, array $data, Action $action) => TrackingActions::attempt($action, 'Taken off the public site.',
                fn () => app(ProgressUpdates::class)->takeOff(TrackingActions::actor(), $record, (string) TrackingActions::text($data['reason'] ?? null)),
            ));
    }

    /** Whether the public page shows the update: the latest one left on the public site, of a published project. */
    private function whereShown(ProgressUpdate $record): string
    {
        if (! $record->isOnPublicSite()) {
            return 'Taken off';
        }

        $project = $this->project();
        $shown = ProgressUpdate::query()->where('project_id', $project->getKey())->onPublicSite()->latestFirst()->value('id');

        if ((int) $shown !== $record->id) {
            return 'Replaced by a later one';
        }

        return $project->visibility === ProjectVisibility::Published ? 'Shown' : 'Shown once published';
    }

    private function project(): Project
    {
        return TrackingActions::project($this->getOwnerRecord());
    }
}
