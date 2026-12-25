<?php

namespace App\Modules\BusinessProcesses\Filament\Resources\Approvals;

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\ApprovalKinds;
use App\Modules\BusinessProcesses\Approvals\ApprovalRefused;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Filament\Proposals\ProposalForm;
use App\Modules\BusinessProcesses\Filament\Proposals\ProposalForms;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * The steps on an item's page (AP1). Each button shows only to whom it fits
 * and says why when it is held; Approvals checks everything again and does
 * the work. A refusal is shown and changes nothing.
 */
final class ApprovalActions
{
    public static function take(): Action
    {
        return Action::make('take')
            ->label('Take to review')
            ->icon('heroicon-o-hand-raised')
            ->color('primary')
            ->authorize('decide')
            ->visible(fn (ApprovalItem $record): bool => $record->status === ApprovalStatus::Submitted
                || ($record->status === ApprovalStatus::InReview && $record->reviewer?->isDeactivated() === true))
            ->disabled(fn (ApprovalItem $record): bool => self::approvals()->blockedByFourEyes(self::actor(), $record))
            ->tooltip(fn (ApprovalItem $record): ?string => self::approvals()->blockedByFourEyes(self::actor(), $record)
                ? 'You sent it, so another approver decides it (four-eyes rule).'
                : null)
            ->requiresConfirmation()
            ->modalHeading(fn (ApprovalItem $record): string => "Take item #{$record->id} to review?")
            ->modalDescription('Other approvers see it is with you. Put it back if you can’t finish it.')
            ->modalSubmitActionLabel('Take it')
            ->action(fn (ApprovalItem $record, Action $action) => self::attempt($action, $record, 'It is with you now.',
                fn () => self::approvals()->take(self::actor(), $record)));
    }

    public static function putBack(): Action
    {
        return Action::make('putBack')
            ->label('Put back')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('gray')
            ->authorize('decide')
            ->visible(fn (ApprovalItem $record): bool => self::isReviewing($record))
            ->requiresConfirmation()
            ->modalHeading(fn (ApprovalItem $record): string => "Put item #{$record->id} back?")
            ->modalDescription('It waits for an approver again.')
            ->modalSubmitActionLabel('Put it back')
            ->action(fn (ApprovalItem $record, Action $action) => self::attempt($action, $record, 'Put back. It waits for an approver again.',
                fn () => self::approvals()->putBack(self::actor(), $record)));
    }

    public static function approve(): Action
    {
        return Action::make('approve')
            ->label('Approve')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->authorize('decide')
            ->visible(fn (ApprovalItem $record): bool => self::isReviewing($record))
            ->disabled(fn (ApprovalItem $record): bool => self::approvals()->whyNotApprovable($record) !== null)
            ->tooltip(fn (ApprovalItem $record): ?string => self::approvals()->whyNotApprovable($record))
            ->modalHeading(fn (ApprovalItem $record): string => "Approve item #{$record->id}?")
            ->modalDescription(fn (ApprovalItem $record): string => ApprovalText::approving($record).' It is approved as it is on this page.')
            ->schema([self::text('note', 'Note', required: false)])
            ->modalSubmitActionLabel('Approve it')
            ->action(fn (ApprovalItem $record, array $data, Action $action) => self::attempt($action, $record, 'Approved.',
                fn () => self::approvals()->approve(self::actor(), $record, self::textFrom($data, 'note'))));
    }

    public static function returnForChanges(): Action
    {
        return Action::make('returnForChanges')
            ->label('Return for changes')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('warning')
            ->authorize('decide')
            ->visible(fn (ApprovalItem $record): bool => self::isReviewing($record))
            ->modalHeading(fn (ApprovalItem $record): string => "Return item #{$record->id} for changes?")
            ->modalDescription('The public site doesn’t change. The people who sent it can fix it and send it again.')
            ->schema([self::text('reason', 'What should change', required: true)])
            ->modalSubmitActionLabel('Return it')
            ->action(fn (ApprovalItem $record, array $data, Action $action) => self::attempt($action, $record, 'Returned for changes.',
                fn () => self::approvals()->returnForChanges(self::actor(), $record, self::textFrom($data, 'reason') ?? '')));
    }

    public static function reject(): Action
    {
        return Action::make('reject')
            ->label('Reject')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->authorize('decide')
            ->visible(fn (ApprovalItem $record): bool => self::isReviewing($record))
            ->modalHeading(fn (ApprovalItem $record): string => "Reject item #{$record->id}?")
            ->modalDescription('The public site doesn’t change, and this item can’t be sent again. It can be sent later as a new item.')
            ->schema([self::text('reason', 'Reason', required: true)])
            ->modalSubmitActionLabel('Reject it')
            ->action(fn (ApprovalItem $record, array $data, Action $action) => self::attempt($action, $record, 'Rejected.',
                fn () => self::approvals()->reject(self::actor(), $record, self::textFrom($data, 'reason') ?? '')));
    }

    public static function resubmit(): Action
    {
        return Action::make('resubmit')
            ->label('Send again')
            ->icon('heroicon-o-paper-airplane')
            ->color('primary')
            ->visible(fn (ApprovalItem $record): bool => $record->status === ApprovalStatus::Returned
                && self::kinds()->has($record->kind)
                && Gate::forUser(self::actor())->allows('submit', [ApprovalItem::class, self::kinds()->get($record->kind), $record->project]))
            ->modalHeading(fn (ApprovalItem $record): string => "Send item #{$record->id} again?")
            ->modalDescription(fn (ApprovalItem $record): string => self::proposalForm($record) === null
                ? 'It is sent as the project is now. An approver sees what changed since the last time.'
                : 'Change what the approver asked for, then send it. An approver sees what changed since the last time.')
            ->fillForm(fn (ApprovalItem $record): array => self::proposalForm($record)?->fill($record->project, self::kinds()->get($record->kind)->proposal($record->latestRevision->snapshot)) ?? [])
            ->schema(fn (ApprovalItem $record): array => [
                ...self::proposalForm($record)?->components($record->project) ?? [],
                self::kinds()->get($record->kind)->needsReason()
                    ? self::text('note', 'Reason', required: true)->helperText('Required. The approver sees it, and it goes to the audit log.')
                    : self::text('note', 'What you changed', required: false),
            ])
            ->modalSubmitActionLabel('Send it')
            ->action(fn (ApprovalItem $record, array $data, Action $action) => self::attempt($action, $record, 'Sent again. It waits for an approver.',
                fn () => self::approvals()->resubmit(self::actor(), $record, self::textFrom($data, 'note'), self::proposalForm($record)?->proposal($data))));
    }

    public static function withdraw(): Action
    {
        return Action::make('withdraw')
            ->label('Withdraw')
            ->icon('heroicon-o-trash')
            ->color('gray')
            ->visible(fn (ApprovalItem $record): bool => in_array($record->status, [ApprovalStatus::Submitted, ApprovalStatus::Returned], true)
                && $record->wasSentBy(self::actor()))
            ->modalHeading(fn (ApprovalItem $record): string => "Withdraw item #{$record->id}?")
            ->modalDescription('Nobody approves it, and the public site doesn’t change. It stays in the history.')
            ->schema([self::text('note', 'Why', required: false)])
            ->modalSubmitActionLabel('Withdraw it')
            ->action(fn (ApprovalItem $record, array $data, Action $action) => self::attempt($action, $record, 'Withdrawn.',
                fn () => self::approvals()->withdraw(self::actor(), $record, self::textFrom($data, 'note'))));
    }

    /** @return list<Action> */
    public static function all(): array
    {
        return [self::take(), self::approve(), self::returnForChanges(), self::reject(), self::putBack(), self::resubmit(), self::withdraw()];
    }

    private static function isReviewing(ApprovalItem $record): bool
    {
        return $record->status === ApprovalStatus::InReview && $record->reviewer_id === self::actor()->getKey();
    }

    private static function text(string $name, string $label, bool $required): Textarea
    {
        return Textarea::make($name)
            ->label($label)
            ->helperText($required ? 'Required. The people who sent it see it, and it goes to the audit log.' : 'Optional. It goes to the item’s history and the audit log.')
            ->required($required)
            ->rows(3)
            ->maxLength(Approvals::MAX_TEXT_LENGTH);
    }

    /** @param  array<string, mixed>  $data */
    private static function textFrom(array $data, string $name): ?string
    {
        return is_string($data[$name] ?? null) ? $data[$name] : null;
    }

    /**
     * Takes the step; on a refusal, says why and keeps the window open. The
     * page's copy of the item is read again either way, so its buttons match.
     *
     * @param  Closure(): ApprovalItem  $step
     */
    private static function attempt(Action $action, ApprovalItem $record, string $done, Closure $step): void
    {
        try {
            $step();
        } catch (ApprovalRefused $refusal) {
            $record->refresh();
            Notification::make()->danger()->title($refusal->getMessage())->send();
            $action->halt();

            return;
        }

        $record->refresh();
        Notification::make()->success()->title($done)->send();
    }

    private static function approvals(): Approvals
    {
        return app(Approvals::class);
    }

    private static function kinds(): ApprovalKinds
    {
        return app(ApprovalKinds::class);
    }

    private static function proposalForm(ApprovalItem $record): ?ProposalForm
    {
        return app(ProposalForms::class)->for($record->kind);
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
