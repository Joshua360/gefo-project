<?php

namespace App\Modules\IdentityAdministration\Invitations;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\IdentityAdministration\Filament\Resources\Users\UserResource;
use App\Modules\IdentityAdministration\Notifications\InvitationWasRequested;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Notifications\Dispatcher as Notifications;
use Illuminate\Support\Facades\Date;

/**
 * "Ask for a new invitation" on an expired link (ST1). Only someone holding a
 * genuine link gets that far: the link is signed. The super admins are told
 * at most once an hour per person, and the Users screen shows the request
 * until a new invitation is sent.
 */
final class InvitationRequests
{
    private const int SECONDS_BETWEEN_REQUESTS = 3600;

    public function __construct(
        private readonly RateLimiter $limiter,
        private readonly AuditTrail $audit,
        private readonly Notifications $notifications,
    ) {}

    /** Someone invited, still active and not yet joined may ask. */
    public function mayAsk(User $invitee): bool
    {
        return ! $invitee->hasJoined() && ! $invitee->isDeactivated();
    }

    public function ask(User $invitee): void
    {
        if (! $this->mayAsk($invitee)) {
            return;
        }

        $key = 'staff-invitation-request:'.hash('sha256', $invitee->email);

        if ($this->limiter->tooManyAttempts($key, 1)) {
            return;
        }

        $this->limiter->hit($key, self::SECONDS_BETWEEN_REQUESTS);

        $invitee->forceFill(['invitation_requested_at' => Date::now()])->saveQuietly();
        $this->audit->record(AuditEvent::InvitationRequested, $invitee);

        $superAdmins = User::query()
            ->role(Role::SuperAdmin->value)
            ->whereNull('deactivated_at')
            ->whereNotNull('password')
            ->get();

        rescue(fn () => $this->notifications->send(
            $superAdmins,
            new InvitationWasRequested($invitee, UserResource::getUrl(panel: 'admin')),
        ));
    }
}
