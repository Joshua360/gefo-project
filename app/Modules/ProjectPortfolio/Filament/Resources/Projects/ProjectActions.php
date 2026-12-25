<?php

namespace App\Modules\ProjectPortfolio\Filament\Resources\Projects;

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\ApprovalRefused;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\ApprovalResource;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\ProjectPortfolio\Corrections\ProjectCorrectionApproval;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\ManualProjects\ManualProjects;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublicationApproval;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublishing;
use App\Modules\ProjectPortfolio\Publishing\PublishingRefused;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Putting a project on the public site and taking it off, correcting its
 * GEF fields, and adding one GEF's feed doesn't list. A draft, a correction
 * and a project added by hand go to Approvals (step 9), and an approver
 * decides them there. Unpublishing stays immediate, for OFP approvers and
 * the super admin (ProjectPolicy::unpublish), with a reason: it only removes
 * public data, and may be urgent. The services check everything again; a
 * refusal is shown and changes nothing.
 */
final class ProjectActions
{
    /**
     * Sends a draft project to Approvals (step 9a). Shown to those who may
     * send it (sync.resolve) while nothing about it waits there already;
     * held, with the reason, while items wait in the review queue.
     */
    public static function sendForApproval(): Action
    {
        return Action::make('sendForApproval')
            ->label('Send for approval')
            ->icon('heroicon-o-paper-airplane')
            ->color('primary')
            ->visible(fn (Project $record): bool => $record->visibility === ProjectVisibility::Draft
                && $record->publicationApproval === null
                && Gate::forUser(self::actor())->allows('submit', [ApprovalItem::class, app(ProjectPublicationApproval::class), $record]))
            // Clicking would only be refused: say why instead.
            ->disabled(fn (Project $record): bool => ProjectText::waiting($record) > 0)
            ->tooltip(fn (Project $record): ?string => ProjectText::waiting($record) > 0
                ? 'Items wait in the review queue. Decide them first.'
                : null)
            ->modalHeading(fn (Project $record): string => "Send GEF {$record->gef_project_id} for approval?")
            ->modalDescription(fn (Project $record): string => ProjectText::beforePublishing($record).' An OFP approver checks it in Approvals and publishes it.')
            ->schema([
                Textarea::make('note')
                    ->label('Note for the approver')
                    ->helperText('Optional. It goes to the item’s history and the audit log.')
                    ->rows(2)
                    ->maxLength(Approvals::MAX_TEXT_LENGTH),
            ])
            ->modalSubmitActionLabel('Send')
            ->action(function (Project $record, array $data, Action $action): void {
                self::send($action, $record, "Sent for approval. GEF {$record->gef_project_id} goes on the public site once an approver approves it.",
                    fn () => app(Approvals::class)->submit(self::actor(), ProjectPublicationApproval::KEY, $record, is_string($data['note'] ?? null) ? $data['note'] : null));
            });
    }

    /** The project's request to publish it, in Approvals, while it waits or was returned. */
    public static function openApproval(): Action
    {
        return Action::make('openApproval')
            ->label(fn (Project $record): string => $record->publicationApproval?->status === ApprovalStatus::Returned
                ? 'Returned for changes: open in Approvals'
                : 'Waiting in Approvals')
            ->icon('heroicon-o-check-badge')
            ->color(fn (Project $record): string => $record->publicationApproval?->status === ApprovalStatus::Returned ? 'danger' : 'gray')
            ->visible(fn (Project $record): bool => $record->publicationApproval !== null
                && Gate::forUser(self::actor())->allows('view', $record->publicationApproval))
            ->url(fn (Project $record): ?string => $record->publicationApproval === null
                ? null
                : ApprovalResource::getUrl('view', ['record' => $record->publicationApproval]));
    }

    /**
     * DC3: new values for the project's GEF fields, with a reason, sent to
     * Approvals; the project changes once an approver approves. Shown to
     * those who may correct the project (ProjectPolicy::proposeCorrection)
     * while no correction of it waits there already; held, with the reason,
     * while items wait in the review queue.
     */
    public static function proposeCorrection(): Action
    {
        return Action::make('proposeCorrection')
            ->label('Propose correction')
            ->icon('heroicon-o-pencil-square')
            ->color('gray')
            ->visible(fn (Project $record): bool => $record->correctionApproval === null
                && Gate::forUser(self::actor())->allows('submit', [ApprovalItem::class, app(ProjectCorrectionApproval::class), $record]))
            ->disabled(fn (Project $record): bool => ProjectText::waiting($record) > 0)
            ->tooltip(fn (Project $record): ?string => ProjectText::waiting($record) > 0
                ? 'Items wait in the review queue. Decide them first.'
                : null)
            ->modalHeading(fn (Project $record): string => "Correct GEF {$record->gef_project_id}")
            ->modalDescription(fn (Project $record): string => $record->source === ProjectSource::Manual
                ? 'Change any of the fields. An OFP approver checks the change in Approvals; until then the project shows what it shows now.'
                : 'Change the fields GEF has wrong. An OFP approver checks the correction in Approvals; until then the project shows GEF’s values. Once approved, the public site marks each corrected field “Differs from GEF”, and GEF’s value is kept beside it.')
            ->fillForm(fn (Project $record): array => app(CorrectionForm::class)->fill($record, []))
            ->schema(fn (Project $record): array => [
                ...app(CorrectionForm::class)->components($record),
                Textarea::make('reason')
                    ->label('Reason')
                    ->helperText('Required: why GEF’s value is wrong, and where the right one comes from. The approver sees it, and it goes to the audit log.')
                    ->required()
                    ->rows(2)
                    ->maxLength(Approvals::MAX_TEXT_LENGTH),
            ])
            ->modalSubmitActionLabel('Send for approval')
            ->action(function (Project $record, array $data, Action $action): void {
                self::send($action, $record, 'Correction sent. The project changes once an approver approves it.',
                    fn () => app(Approvals::class)->submit(
                        self::actor(),
                        ProjectCorrectionApproval::KEY,
                        $record,
                        is_string($data['reason'] ?? null) ? $data['reason'] : null,
                        app(CorrectionForm::class)->proposal($data),
                    ));
            });
    }

    /** The project's correction in Approvals, while it waits or was returned. */
    public static function openCorrection(): Action
    {
        return Action::make('openCorrection')
            ->label(fn (Project $record): string => $record->correctionApproval?->status === ApprovalStatus::Returned
                ? 'Correction returned: open in Approvals'
                : 'Correction waiting in Approvals')
            ->icon('heroicon-o-pencil-square')
            ->color(fn (Project $record): string => $record->correctionApproval?->status === ApprovalStatus::Returned ? 'danger' : 'gray')
            ->visible(fn (Project $record): bool => $record->correctionApproval !== null
                && Gate::forUser(self::actor())->allows('view', $record->correctionApproval))
            ->url(fn (Project $record): ?string => $record->correctionApproval === null
                ? null
                : ApprovalResource::getUrl('view', ['record' => $record->correctionApproval]));
    }

    /**
     * DC4: a project GEF's feed doesn't list yet, saved as a draft and sent
     * for approval at once. For those who may add one (ProjectPolicy::addByHand).
     */
    public static function addByHand(): Action
    {
        return Action::make('addByHand')
            ->label('New project (not in GEF feed)')
            ->icon('heroicon-o-plus')
            ->color('gray')
            ->visible(fn (): bool => Gate::forUser(self::actor())->allows('addByHand', Project::class))
            ->modalHeading('New project (not in GEF feed)')
            ->modalDescription('For a GEF project that GEF’s public feed doesn’t list yet. It is saved as a draft and sent for approval; the public site shows it, marked “Not in GEF’s public feed”, once an approver approves it. When the feed lists the same GEF ID, the review queue offers to merge them.')
            ->schema([
                TextInput::make('gef_project_id')
                    ->label('GEF ID')
                    ->helperText('As GEF’s website shows it on the project’s page, such as 10589.')
                    ->required()
                    ->maxLength(10)
                    ->regex('/^[1-9][0-9]{0,9}$/'),
                Select::make('cycle')
                    ->label('GEF cycle')
                    ->required()
                    ->options(fn (): array => Cycle::query()->orderBy('starts_on')->pluck('name', 'code')->all()),
                ...CorrectionForm::fields(),
                Textarea::make('note')
                    ->label('Note for the approver')
                    ->helperText('Optional, such as where the details come from. It goes to the item’s history and the audit log.')
                    ->rows(2)
                    ->maxLength(Approvals::MAX_TEXT_LENGTH),
            ])
            ->modalSubmitActionLabel('Save and send for approval')
            ->action(function (array $data, Action $action): void {
                try {
                    $item = app(ManualProjects::class)->add(self::actor(), $data, is_string($data['note'] ?? null) ? $data['note'] : null);
                } catch (ApprovalRefused $refusal) {
                    Notification::make()->danger()->title($refusal->getMessage())->send();
                    $action->halt();

                    return;
                }

                Notification::make()->success()->title("GEF {$item->project->gef_project_id} saved as a draft and sent for approval.")->send();
                $action->redirect(ProjectResource::getUrl('view', ['record' => $item->project]));
            });
    }

    public static function unpublish(): Action
    {
        return Action::make('unpublish')
            ->label('Unpublish')
            ->icon('heroicon-o-eye-slash')
            ->color('gray')
            ->visible(fn (Project $record): bool => $record->visibility === ProjectVisibility::Published)
            ->authorize('unpublish')
            ->modalHeading(fn (Project $record): string => "Take GEF {$record->gef_project_id} off the public site?")
            ->modalDescription('The public site stops listing it and leaves it out of the totals. Everything else stays, corrections included, and it is a draft until someone publishes it again.')
            ->schema([self::reason()])
            ->modalSubmitActionLabel('Unpublish')
            ->action(fn (Project $record, array $data, Action $action) => self::attempt($action, $record, "Taken off the public site. GEF {$record->gef_project_id} is a draft again.",
                fn () => app(ProjectPublishing::class)->unpublish(self::actor(), $record, self::reasonFrom($data)),
            ));
    }

    private static function reason(): Textarea
    {
        return Textarea::make('reason')
            ->label('Reason')
            ->helperText('Required. It goes to the audit log.')
            ->required()
            ->rows(2)
            ->maxLength(ProjectPublishing::MAX_REASON_LENGTH);
    }

    /**
     * Unpublishes; on a refusal, says why and keeps the window
     * open. The page's copy of the project is read again either way, so its
     * buttons match the project.
     *
     * @param  Closure(): Project  $change
     */
    private static function attempt(Action $action, Project $record, string $done, Closure $change): void
    {
        try {
            $change();
        } catch (PublishingRefused $refusal) {
            $record->refresh();
            Notification::make()->danger()->title($refusal->getMessage())->send();
            $action->halt();

            return;
        }

        $record->refresh();
        Notification::make()->success()->title($done)->send();
    }

    /**
     * Sends something to Approvals; on a refusal, says why and keeps the
     * window open. The page's copy of the project is read again either way.
     *
     * @param  Closure(): ApprovalItem  $send
     */
    private static function send(Action $action, Project $record, string $done, Closure $send): void
    {
        try {
            $send();
        } catch (ApprovalRefused $refusal) {
            $record->refresh();
            Notification::make()->danger()->title($refusal->getMessage())->send();
            $action->halt();

            return;
        }

        $record->refresh();
        Notification::make()->success()->title($done)->send();
    }

    /** @param  array<string, mixed>  $data */
    private static function reasonFrom(array $data): string
    {
        return is_string($data['reason'] ?? null) ? $data['reason'] : '';
    }

    private static function actor(): User
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User) {
            throw new AuthorizationException;
        }

        return $user;
    }
}
