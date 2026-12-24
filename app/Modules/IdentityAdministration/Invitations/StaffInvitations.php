<?php

namespace App\Modules\IdentityAdministration\Invitations;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\IdentityAdministration\Notifications\StaffInvitation;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\Auth\PasswordBrokerFactory;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Routing\UrlGenerator as RoutingUrlGenerator;
use LogicException;

/**
 * Invitations are the only way into the portal (ST1, UJ9). An invitation is a
 * one-time link to set the first password; a new one replaces the old.
 */
final class StaffInvitations
{
    public const string BROKER = 'invitations';

    public const string ROUTE = 'filament.admin.auth.invitation.accept';

    public function __construct(
        private readonly PasswordBrokerFactory $brokers,
        private readonly UrlGenerator $urls,
        private readonly Repository $config,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * Emails a new invitation link, or returns it instead when $showLink is
     * true (for an environment without email yet, O9). Any earlier link for
     * this person stops working, and an open request for a new invitation is
     * answered.
     *
     * @param  array<string, mixed>  $details  what the invitation gives, for the audit log
     */
    public function invite(User $user, array $details = [], bool $showLink = false, AuditEvent $event = AuditEvent::InvitationSent): ?string
    {
        if ($user->hasJoined() || $user->isDeactivated()) {
            throw new LogicException('Only active people who have not joined yet can be invited.');
        }

        $link = $this->newLink($user);

        if ($user->invitation_requested_at !== null) {
            $user->forceFill(['invitation_requested_at' => null])->saveQuietly();
        }

        if (! $showLink) {
            $user->notify(new StaffInvitation($link, $this->validForHours()));
        }

        $this->audit->record($event, $user, [...$details, 'delivered_by' => $showLink ? 'shown_to_operator' : 'email']);

        return $showLink ? $link : null;
    }

    /**
     * Whether this server can email an invitation. Where mail only goes to
     * the log, as on Railway until O9, the screens show the link instead, for
     * the super admin to pass on privately.
     */
    public function canEmail(): bool
    {
        return ! in_array($this->config->get('mail.default'), ['log', 'array', null], true);
    }

    /** The invitation link stops working, if there is one. */
    public function withdraw(User $user): void
    {
        $this->broker()->deleteToken($user);
    }

    public function broker(): PasswordBroker
    {
        $broker = $this->brokers->broker(self::BROKER);

        if (! $broker instanceof PasswordBroker) {
            throw new LogicException('The invitations broker must be a database password broker (config/auth.php).');
        }

        return $broker;
    }

    public function validForHours(): int
    {
        $minutes = $this->config->get('auth.passwords.'.self::BROKER.'.expire');

        return intdiv(is_int($minutes) ? $minutes : 72 * 60, 60);
    }

    private function newLink(User $user): string
    {
        $token = $this->broker()->createToken($user);

        if (! $this->urls instanceof RoutingUrlGenerator) {
            throw new LogicException('Invitation links need the routing URL generator.');
        }

        // The token is the secret, and the broker expires it after 72 hours.
        // The signature stops anyone changing the email in the link. It has no
        // expiry of its own, so an old link shows "ask for a new invitation"
        // rather than a bare error page.
        return $this->urls->signedRoute(self::ROUTE, ['email' => $user->email, 'token' => $token]);
    }
}
