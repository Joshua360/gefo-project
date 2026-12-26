<?php

use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

/*
| Pest runs both kinds of tests: Pest files like the ones below, and the
| PHPUnit classes already in tests/Feature. Pest feature tests boot Laravel
| through Tests\TestCase. Unit tests run without the framework.
| Tests that write to the database opt in with uses(RefreshDatabase::class).
*/

pest()->extend(TestCase::class)->in('Feature');

/**
 * Makes the mail server refuse every message, as a real one does when it is
 * down or rejects the sender, and sends notifications for real again where a
 * test faked them.
 */
function mailServerRefuses(): void
{
    Mail::extend('refusing', static fn () => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('550 Mailbox unavailable');
        }

        public function __toString(): string
        {
            return 'refusing://';
        }
    });

    config(['mail.default' => 'refusing', 'mail.mailers.refusing' => ['transport' => 'refusing']]);
    // Notification::fake() also replaced the container's manager, so build a new one.
    Notification::swap(new ChannelManager(app()));
}

/**
 * A mail server that accepts every message and keeps it, so a test can read
 * what was sent. The portal counts it as set up, unlike the array mailer.
 */
function mailServerCaptures(): ArrayTransport
{
    $transport = new ArrayTransport;
    Mail::extend('capturing', static fn () => $transport);

    config(['mail.default' => 'capturing', 'mail.mailers.capturing' => ['transport' => 'capturing']]);
    Notification::swap(new ChannelManager(app()));

    return $transport;
}
