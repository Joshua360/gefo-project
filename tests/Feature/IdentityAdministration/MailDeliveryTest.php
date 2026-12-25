<?php

use App\Modules\IdentityAdministration\Notifications\MailDelivery;
use Illuminate\Mail\Transport\ResendTransport;
use Illuminate\Support\Facades\Mail;

/*
| Emails that hold a one-time link go only through a mailer that delivers
| (decided 25 Dec 2026): never through one that keeps the message, such as
| the log, where anyone who reads the logs would find the link.
*/

function mailDelivers(): bool
{
    return app(MailDelivery::class)->isSetUp();
}

it('counts a mailer that sends as set up', function (string $mailer) {
    config(['mail.default' => $mailer]);

    expect(mailDelivers())->toBeTrue();
})->with(['smtp', 'ses', 'postmark', 'sendmail']);

it('counts Resend only with its API key', function (array $settings, bool $delivers) {
    config(['mail.default' => 'resend', 'services.resend.key' => null, ...$settings]);

    expect(mailDelivers())->toBe($delivers);
})->with([
    'no key' => [[], false],
    'a blank key' => [['services.resend.key' => '  '], false],
    'RESEND_API_KEY' => [['services.resend.key' => 're_test_key'], true],
    "the mailer's own key" => [['mail.mailers.resend.key' => 're_test_key'], true],
]);

it('sends through Resend when MAIL_MAILER is resend', function () {
    config(['services.resend.key' => 're_test_key']);

    expect(Mail::mailer('resend')->getSymfonyTransport())->toBeInstanceOf(ResendTransport::class);
});

it('does not count a mailer that keeps the message, or none', function (?string $mailer) {
    config(['mail.default' => $mailer]);

    expect(mailDelivers())->toBeFalse();
})->with([
    'the log' => 'log',
    'the array' => 'array',
    'none' => null,
    'empty' => '',
    'one that is not defined' => 'no-such-mailer',
]);

it('looks at the transport, not the name', function () {
    config(['mail.default' => 'quiet', 'mail.mailers.quiet' => ['transport' => 'log']]);

    expect(mailDelivers())->toBeFalse();
});

it('counts a failover or round robin only if every mailer it lists sends', function (string $transport, array $mailers, bool $delivers) {
    config(['mail.default' => 'several', 'mail.mailers.several' => ['transport' => $transport, 'mailers' => $mailers]]);

    expect(mailDelivers())->toBe($delivers);
})->with([
    'failover, all sending' => ['failover', ['smtp', 'postmark'], true],
    'failover ending in the log' => ['failover', ['smtp', 'log'], false],
    'round robin with the log' => ['roundrobin', ['log', 'smtp'], false],
    'an empty list' => ['failover', [], false],
    'a list naming itself' => ['failover', ['smtp', 'several'], false],
]);

it('does not count the failover mailer Laravel ships, which ends in the log', function () {
    config(['mail.default' => 'failover']);

    expect(mailDelivers())->toBeFalse();
});
