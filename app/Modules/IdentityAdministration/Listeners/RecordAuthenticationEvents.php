<?php

namespace App\Modules\IdentityAdministration\Listeners;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\IdentityAdministration\Notifications\PasswordWasChanged;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Date;

/** Puts Laravel's sign-in events in the audit log. */
final class RecordAuthenticationEvents
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @return array<class-string, string> */
    public function subscribe(): array
    {
        return [
            Login::class => 'signedIn',
            Failed::class => 'signInFailed',
            Logout::class => 'signedOut',
            PasswordReset::class => 'passwordReset',
        ];
    }

    public function signedIn(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $event->user->forceFill(['last_login_at' => Date::now()])->saveQuietly();
        $this->audit->record(AuditEvent::SignedIn, $event->user, causer: $event->user);
    }

    /** An unknown email is recorded without the address: it may be a mistyped password. */
    public function signInFailed(Failed $event): void
    {
        $user = $event->user instanceof User ? $event->user : null;

        $this->audit->record(AuditEvent::SignInFailed, $user, ['known_account' => $user !== null]);
    }

    public function signedOut(Logout $event): void
    {
        if ($event->user instanceof User) {
            $this->audit->record(AuditEvent::SignedOut, $event->user, causer: $event->user);
        }
    }

    public function passwordReset(PasswordReset $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $this->audit->record(AuditEvent::PasswordReset, $event->user, causer: $event->user);
        PasswordWasChanged::sendTo($event->user);
    }
}
