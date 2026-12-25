<?php

namespace App\Modules\IdentityAdministration\Invitations;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\IdentityAdministration\Notifications\MailDelivery;
use App\Modules\IdentityAdministration\Notifications\StaffInvitation;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\Auth\PasswordBrokerFactory;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Routing\UrlGenerator as RoutingUrlGenerator;
use LogicException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Invitations are the only way into the portal (ST1, UJ9). An invitation is a
 * one-time link to set the first password; a new one replaces the old. It goes
 * by email, never on a screen or in the log (decided 25 Dec 2026). Only
 * `gef:create-super-admin --show-link` prints one, for when email isn't working.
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
        private readonly MailDelivery $mail,
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * Emails a new invitation link. Any earlier link for this person stops
     * working, and an open request for a new invitation is answered. If the
     * email can't be sent, nothing changes and an earlier link still works.
     *
     * The email goes out inside the transaction, so that a refused email
     * leaves no new link behind. If the commit itself then failed, the person
     * would hold a link that doesn't work, and could ask for a new one.
     *
     * @param  array<string, mixed>  $details  what the invitation gives, for the audit log
     *
     * @throws InvitationNotSent
     */
    public function invite(User $user, array $details = [], AuditEvent $event = AuditEvent::InvitationSent): void
    {
        $this->ensureInvitable($user);

        if (! $this->mail->isSetUp()) {
            throw InvitationNotSent::noEmail();
        }

        try {
            $this->db->transaction(function () use ($user, $details, $event): void {
                $user->notify(new StaffInvitation($this->newLink($user), $this->validForHours()));
                $this->recordInvitation($user, $event, [...$details, 'delivered_by' => 'email']);
            });
        } catch (TransportExceptionInterface $failure) {
            report($failure);

            throw InvitationNotSent::refused($failure);
        }
    }

    /**
     * A new invitation link for whoever runs `gef:create-super-admin
     * --show-link`, when this server's email isn't working. The command prints
     * it once; it is never stored or logged, and the audit log says it was
     * shown rather than emailed.
     *
     * @param  array<string, mixed>  $details  what the invitation gives, for the audit log
     */
    public function linkForOperator(User $user, array $details = []): string
    {
        $this->ensureInvitable($user);

        return $this->db->transaction(function () use ($user, $details): string {
            $link = $this->newLink($user);
            $this->recordInvitation($user, AuditEvent::InvitationSent, [...$details, 'delivered_by' => 'shown_to_operator']);

            return $link;
        });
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

    private function ensureInvitable(User $user): void
    {
        if ($user->hasJoined() || $user->isDeactivated()) {
            throw new LogicException('Only active people who have not joined yet can be invited.');
        }
    }

    /**
     * Answers an open request for a new invitation, and logs this one.
     *
     * @param  array<string, mixed>  $details
     */
    private function recordInvitation(User $user, AuditEvent $event, array $details): void
    {
        if ($user->invitation_requested_at !== null) {
            $user->forceFill(['invitation_requested_at' => null])->saveQuietly();
        }

        $this->audit->record($event, $user, $details);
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
