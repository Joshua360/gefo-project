<?php

namespace App\Modules\IdentityAdministration\Invitations;

use RuntimeException;
use Throwable;

/**
 * An invitation that wasn't emailed. Nothing was changed: no account was
 * created, and an earlier link still works. The message is written for the
 * super admin.
 */
final class InvitationNotSent extends RuntimeException
{
    private function __construct(string $message, public readonly bool $emailIsSetUp, ?Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }

    /** This server has no mailer that delivers (MailDelivery). */
    public static function noEmail(): self
    {
        return new self(
            'This server can’t send email yet, so no invitation was sent. Ask whoever runs the server to set up email. Nothing was changed.',
            emailIsSetUp: false,
        );
    }

    /** The mail server didn't take the email. */
    public static function refused(Throwable $failure): self
    {
        return new self(
            'The invitation email couldn’t be sent, because the mail server didn’t take it. Try again in a few minutes, or ask whoever runs the server to check its email settings. Nothing was changed.',
            emailIsSetUp: true,
            previous: $failure,
        );
    }
}
