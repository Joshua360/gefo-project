<?php

namespace App\Modules\IdentityAdministration\Listeners;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\AccountLoginThrottle;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;

/** Feeds the per-account sign-in limit from Laravel's sign-in events. */
final class ThrottleStaffLogins
{
    public function __construct(
        private readonly AccountLoginThrottle $throttle,
        private readonly AuditTrail $audit,
    ) {}

    /** @return array<class-string, string> */
    public function subscribe(): array
    {
        return [
            Failed::class => 'countFailure',
            Login::class => 'forgetFailures',
        ];
    }

    public function countFailure(Failed $event): void
    {
        $email = $event->credentials['email'] ?? null;

        if (! is_string($email) || ! $this->throttle->recordFailure($email)) {
            return;
        }

        $user = $event->user instanceof User ? $event->user : null;
        $this->audit->record(AuditEvent::SignInPaused, $user, [
            'known_account' => $user !== null,
            'minutes' => intdiv(AccountLoginThrottle::LOCKOUT_SECONDS, 60),
        ]);
    }

    public function forgetFailures(Login $event): void
    {
        if ($event->user instanceof User) {
            $this->throttle->clearFailures($event->user->email);
        }
    }
}
