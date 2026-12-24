<?php

namespace App\Modules\IdentityAdministration\Filament\Resources\Users;

use App\Models\User;
use App\Modules\IdentityAdministration\Filament\Resources\Users\Pages\ListUsers;
use App\Modules\IdentityAdministration\Invitations\StaffInvitations;
use App\Modules\IdentityAdministration\Users\ChangeStaffAccess;
use App\Modules\IdentityAdministration\Users\DeactivateStaffMember;
use App\Modules\IdentityAdministration\Users\InviteStaffMember;
use App\Modules\IdentityAdministration\Users\ReactivateStaffMember;
use App\Modules\IdentityAdministration\Users\ResendInvitation;
use App\Modules\IdentityAdministration\Users\ResetTwoFactor;
use App\Modules\IdentityAdministration\Users\StaffAccessGrant;
use App\Modules\IdentityAdministration\Users\StaffManagementRefused;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The Users screen's buttons. Each asks UserPolicy first, then calls one
 * action class, which checks the rules again and writes the audit log. A
 * refusal is shown to the super admin and changes nothing.
 */
final class UserActions
{
    public static function invite(): Action
    {
        return Action::make('invite')
            ->label('Invite someone')
            ->icon('heroicon-o-user-plus')
            ->authorize('create', User::class)
            ->modalHeading('Invite someone')
            ->modalDescription('They get a link to set their password. It works once, within 72 hours.')
            ->schema([
                TextInput::make('name')->label('Full name')->required()->maxLength(255),
                TextInput::make('email')->label('Email')->email()->required()->maxLength(255),
                ...StaffAccessFields::make(),
            ])
            ->modalSubmitActionLabel('Send the invitation')
            ->action(function (array $data, Action $action, ListUsers $livewire): void {
                $email = (string) ($data['email'] ?? '');
                $link = self::attempt($action, fn (): ?string => app(InviteStaffMember::class)(
                    (string) ($data['name'] ?? ''),
                    $email,
                    self::grant($data),
                ));

                self::deliver($livewire, is_string($link) ? $link : null, "Invitation sent to {$email}.");
            });
    }

    public static function resendInvitation(): Action
    {
        return Action::make('resendInvitation')
            ->label('Send a new invitation')
            ->icon('heroicon-o-envelope')
            ->authorize('resendInvitation')
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => "Send {$record->name} a new invitation?")
            ->modalDescription('The earlier link stops working.')
            ->action(function (User $record, Action $action, ListUsers $livewire): void {
                $link = self::attempt($action, fn (): ?string => app(ResendInvitation::class)($record));

                self::deliver($livewire, is_string($link) ? $link : null, "A new invitation was sent to {$record->email}.");
            });
    }

    public static function changeAccess(): Action
    {
        return Action::make('changeAccess')
            ->label('Change role or access')
            ->icon('heroicon-o-key')
            ->authorize('changeAccess')
            ->modalHeading(fn (User $record): string => "Change {$record->name}’s role or access")
            ->fillForm(fn (User $record): array => [
                'role' => $record->staffRole()?->value,
                'agencies' => $record->agencies()->pluck('agencies.id')->all(),
                'projects' => $record->assignedProjects()->pluck('projects.id')->all(),
            ])
            ->schema(StaffAccessFields::make())
            ->modalSubmitActionLabel('Save')
            ->action(function (array $data, User $record, Action $action): void {
                $changed = self::attempt($action, fn (): bool => app(ChangeStaffAccess::class)(self::actor(), $record, self::grant($data)));

                Notification::make()
                    ->success()
                    ->title($changed === true ? 'Saved. It applies from their next click.' : 'Nothing changed.')
                    ->send();
            });
    }

    public static function resetTwoFactor(): Action
    {
        return Action::make('resetTwoFactor')
            ->label('Reset two-factor')
            ->icon('heroicon-o-device-phone-mobile')
            ->color('danger')
            ->authorize('resetTwoFactor')
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => "Reset {$record->name}’s two-factor?")
            ->modalDescription('Do this only after checking who is asking, by phone or in person. Their authenticator app and recovery codes stop working, and they are signed out everywhere. They set it up again at their next sign-in, and get an email.')
            ->modalSubmitActionLabel('Reset two-factor')
            ->action(function (User $record, Action $action): void {
                self::attempt($action, fn () => app(ResetTwoFactor::class)(self::actor(), $record));

                Notification::make()->success()->title("Two-factor reset for {$record->name}.")->send();
            });
    }

    public static function deactivate(): Action
    {
        return Action::make('deactivate')
            ->label('Deactivate')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->authorize('deactivate')
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => "Deactivate {$record->name}?")
            ->modalDescription('They can’t sign in, and any session they have open ends at their next click. Nothing they did is deleted, and you can reactivate them later.')
            ->modalSubmitActionLabel('Deactivate')
            ->action(function (User $record, Action $action): void {
                self::attempt($action, fn () => app(DeactivateStaffMember::class)(self::actor(), $record));

                Notification::make()->success()->title("{$record->name} is deactivated.")->send();
            });
    }

    public static function reactivate(): Action
    {
        return Action::make('reactivate')
            ->label('Reactivate')
            ->icon('heroicon-o-arrow-uturn-left')
            ->authorize('reactivate')
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => "Reactivate {$record->name}?")
            ->action(function (User $record, Action $action): void {
                $needsInvitation = self::attempt($action, fn (): bool => app(ReactivateStaffMember::class)($record));

                Notification::make()
                    ->success()
                    ->title("{$record->name} is active again.")
                    ->body($needsInvitation === true ? 'They never joined, so send them a new invitation.' : null)
                    ->send();
            });
    }

    /**
     * Shown once, instead of an email, where this server can't send email
     * yet (O9). The link is not stored anywhere.
     */
    public static function invitationLink(): Action
    {
        $hours = app(StaffInvitations::class)->validForHours();

        return Action::make('invitationLink')
            ->authorize('create', User::class)
            ->modalHeading('Pass this link on privately')
            ->modalDescription("This server can’t send email yet, so nothing was emailed. Send the link to the person yourself, by a private channel. It works once, within {$hours} hours, and won’t be shown again.")
            ->fillForm(fn (array $arguments): array => ['link' => is_string($arguments['link'] ?? null) ? $arguments['link'] : ''])
            ->schema([
                TextInput::make('link')->label('Invitation link')->readOnly()->copyable(),
            ])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Done');
    }

    /**
     * Runs a change; on a refusal, tells the super admin why and keeps the
     * form open.
     *
     * @param  Closure(): mixed  $change
     */
    private static function attempt(Action $action, Closure $change): mixed
    {
        try {
            return $change();
        } catch (StaffManagementRefused $refusal) {
            Notification::make()->danger()->title($refusal->getMessage())->send();
            $action->halt();

            return null;
        }
    }

    private static function deliver(ListUsers $livewire, ?string $link, string $sent): void
    {
        if ($link === null) {
            Notification::make()->success()->title($sent)->send();

            return;
        }

        $livewire->replaceMountedAction('invitationLink', ['link' => $link]);
    }

    /** @param  array<string, mixed>  $data */
    private static function grant(array $data): StaffAccessGrant
    {
        return StaffAccessGrant::from(
            $data['role'] ?? null,
            is_iterable($data['agencies'] ?? null) ? $data['agencies'] : [],
            is_iterable($data['projects'] ?? null) ? $data['projects'] : [],
        );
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
