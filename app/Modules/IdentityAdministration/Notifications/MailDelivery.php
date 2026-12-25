<?php

namespace App\Modules\IdentityAdministration\Notifications;

use Illuminate\Contracts\Config\Repository;

/**
 * Whether this server delivers email. The log and array mailers keep a
 * message instead of sending it, so an email that holds a one-time link (an
 * invitation, a password reset) never goes through them: nobody would get
 * it, and the link would sit in the logs for anyone who can read them. A
 * failover or round-robin mailer delivers only if every mailer it lists
 * does, because any of them may end up carrying the message. Resend's API
 * (used where SMTP is blocked, as on Railway's Hobby plan) needs its key.
 */
final class MailDelivery
{
    /** Transports that keep the message instead of sending it. */
    private const array KEEPING_TRANSPORTS = ['log', 'array'];

    /** Transports that hand the message to the mailers they list. */
    private const array LISTING_TRANSPORTS = ['failover', 'roundrobin'];

    public function __construct(private readonly Repository $config) {}

    public function isSetUp(): bool
    {
        return $this->delivers($this->config->get('mail.default'), []);
    }

    /** @param  list<string>  $path  the mailers that listed this one, against a list that names itself */
    private function delivers(mixed $mailer, array $path): bool
    {
        if (! is_string($mailer) || $mailer === '' || in_array($mailer, $path, true)) {
            return false;
        }

        $transport = $this->config->get("mail.mailers.{$mailer}.transport");

        if (! is_string($transport) || $transport === '' || in_array($transport, self::KEEPING_TRANSPORTS, true)) {
            return false;
        }

        if ($transport === 'resend') {
            return $this->filled("mail.mailers.{$mailer}.key") || $this->filled('services.resend.key');
        }

        if (! in_array($transport, self::LISTING_TRANSPORTS, true)) {
            return true;
        }

        $listed = $this->config->get("mail.mailers.{$mailer}.mailers");

        if (! is_array($listed) || $listed === []) {
            return false;
        }

        foreach ($listed as $each) {
            if (! $this->delivers($each, [...$path, $mailer])) {
                return false;
            }
        }

        return true;
    }

    private function filled(string $key): bool
    {
        $value = $this->config->get($key);

        return is_string($value) && trim($value) !== '';
    }
}
