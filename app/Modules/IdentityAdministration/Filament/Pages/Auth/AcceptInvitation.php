<?php

namespace App\Modules\IdentityAdministration\Filament\Pages\Auth;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\IdentityAdministration\Invitations\StaffInvitations;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\PasswordResetResponse;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use SensitiveParameter;

/**
 * Where an invited person sets their first password (ST1). It reuses Filament's
 * reset page and its password rule, with the invitations broker: the link
 * works once, within 72 hours. Two-factor is set up at the first sign-in.
 */
final class AcceptInvitation extends ResetPassword
{
    #[Locked]
    public bool $isUsable = false;

    #[Unexposed]
    public function mount(?string $email = null, #[SensitiveParameter] ?string $token = null): void
    {
        parent::mount($email, $token);

        $invitee = $this->invitee();
        $this->isUsable = $invitee !== null
            && is_string($this->token)
            && $this->invitations()->broker()->tokenExists($invitee, $this->token);
    }

    #[Exposed]
    public function resetPassword(): ?PasswordResetResponse
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        if (! $this->isUsable) {
            return null;
        }

        $password = (string) ($this->form->getState()['password'] ?? '');
        $accepted = null;

        $this->invitations()->broker()->reset(
            ['email' => (string) $this->email, 'token' => (string) $this->token, 'password' => $password],
            function (User $user, #[SensitiveParameter] string $password) use (&$accepted): void {
                if ($user->hasJoined() || $user->isDeactivated()) {
                    return;
                }

                $user->forceFill([
                    'password' => Hash::make($password),
                    'email_verified_at' => Date::now(),
                    'remember_token' => Str::random(60),
                ])->save();

                $accepted = $user;
            },
        );

        if (! $accepted instanceof User) {
            // The link was used, expired or the person joined since the page opened.
            // Rebuild the page now, so it shows the notice instead of the same form.
            $this->isUsable = false;
            $this->cacheSchema('content');

            return null;
        }

        app(AuditTrail::class)->record(AuditEvent::InvitationAccepted, $accepted, causer: $accepted);

        Notification::make()
            ->title('Your password is set')
            ->body('Sign in now. You will then set up two-factor with an authenticator app.')
            ->success()
            ->send();

        return app(PasswordResetResponse::class);
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        if ($this->isUsable) {
            return parent::content($schema);
        }

        return $schema->components([
            Callout::make('This invitation link no longer works')
                ->description("It has expired or has already been used. Ask the portal's super admin for a new one.")
                ->warning(),
            Actions::make([
                Action::make('signIn')
                    ->label('Go to sign in')
                    ->link()
                    ->url((string) Filament::getLoginUrl()),
            ]),
        ]);
    }

    #[Unexposed]
    public function getTitle(): string
    {
        return 'Accept your invitation';
    }

    #[Unexposed]
    public function getHeading(): string
    {
        return 'Accept your invitation';
    }

    #[Unexposed]
    public function getSubheading(): ?string
    {
        return $this->isUsable ? 'Choose a password of at least 12 characters. A phrase of a few words is easy to remember and hard to guess.' : null;
    }

    #[Unexposed]
    public function getResetPasswordFormAction(): Action
    {
        return parent::getResetPasswordFormAction()->label('Set my password');
    }

    /** Someone who was invited and hasn't joined or been deactivated. */
    private function invitee(): ?User
    {
        if (! is_string($this->email) || $this->email === '') {
            return null;
        }

        $user = $this->invitations()->broker()->getUser(['email' => $this->email]);

        return ($user instanceof User && ! $user->hasJoined() && ! $user->isDeactivated()) ? $user : null;
    }

    private function invitations(): StaffInvitations
    {
        return app(StaffInvitations::class);
    }
}
