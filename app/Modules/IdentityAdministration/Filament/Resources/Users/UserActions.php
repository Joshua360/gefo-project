<?php

namespace App\Modules\IdentityAdministration\Filament\Resources\Users;

use App\Models\User;
use App\Modules\IdentityAdministration\Notifications\MailDelivery;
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
            ->disabled(fn (): bool => self::whyNoEmail() !== null)
            ->tooltip(fn (): ?string => self::whyNoEmail())
            ->modalHeading('Invite someone')
            ->modalDescription('They get an email with a link to set their password. It works once, within 72 hours.')
            ->schema([
                TextInput::make('name')->label('Full name')->required()->maxLength(255),
                TextInput::make('email')->label('Email')->email()->required()->maxLength(255),
                ...StaffAccessFields::make(),
            ])
            ->modalSubmitActionLabel('Send the invitation')
            ->action(function (array $data, Action $action): void {
                $email = (string) ($data['email'] ?? '');
                self::attempt($action, fn () => app(InviteStaffMember::class)(
                    (string) ($data['name'] ?? ''),
                    $email,
                    self::grant($data),
                ));

                Notification::make()->success()->title("Invitation sent to {$email}.")->send();
            });
    }

    public static function resendInvitation(): Action
    {
        return Action::make('resendInvitation')
            ->label('Send a new invitation')
            ->icon('heroicon-o-envelope')
            ->authorize('resendInvitation')
            ->disabled(fn (): bool => self::whyNoEmail() !== null)
            ->tooltip(fn (): ?string => self::whyNoEmail())
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => "Send {$record->name} a new invitation?")
            ->modalDescription('They get an email with a new link, and the earlier link stops working.')
            ->action(function (User $record, Action $action): void {
                self::attempt($action, fn () => app(ResendInvitation::class)($record));

                Notification::make()->success()->title("A new invitation was sent to {$record->email}.")->send();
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

    /** Invitations go by email only, so without email the buttons say why they are off. */
    private static function whyNoEmail(): ?string
    {
        return app(MailDelivery::class)->isSetUp()
            ? null
            : 'This server can’t send email yet, and invitations go by email only. Ask whoever runs the server to set up email.';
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
