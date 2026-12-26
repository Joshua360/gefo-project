<?php

namespace App\Modules\BusinessProcesses\Notices;

use App\Modules\BusinessProcesses\Enums\DeliveryStatus;
use App\Modules\BusinessProcesses\Models\NoticeDelivery;
use App\Modules\IdentityAdministration\Notifications\MailDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Emails one notice and records what happened (TOR M09-003): sent, or the
 * error. On a queue worker a failed email is tried again after a minute,
 * then after ten; without one (QUEUE_CONNECTION=sync) it is tried once. It
 * never throws, so a mail problem never fails the step that sent the notice.
 */
final class SendNoticeEmail implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Attempts in all, the first included. */
    public const int ATTEMPTS = 3;

    /** Seconds to wait before the second and third attempts. */
    public const array RETRY_AFTER = [60, 600];

    /** A worker that dies mid-send counts too, so it can't loop forever. */
    public int $tries = self::ATTEMPTS;

    public function __construct(public readonly int $deliveryId) {}

    public function handle(MailDelivery $mail, Repository $config): void
    {
        $delivery = NoticeDelivery::query()->with('user')->find($this->deliveryId);

        if ($delivery === null || $delivery->email_status !== DeliveryStatus::Waiting) {
            return;
        }

        if ($delivery->user->isDeactivated()) {
            self::notSent($delivery, 'The account was deactivated before the email went.');

            return;
        }

        if (! $mail->isSetUp()) {
            self::notSent($delivery, NoticeSender::NO_EMAIL);

            return;
        }

        $attempt = $delivery->email_attempts + 1;

        try {
            $delivery->user->notifyNow(new NoticeEmail($delivery, (string) $config->get('app.url')));
        } catch (Throwable $failure) {
            $this->failedAttempt($delivery, $attempt, $failure);

            return;
        }

        $delivery->forceFill([
            'email_status' => DeliveryStatus::Sent,
            'email_attempts' => $attempt,
            'emailed_at' => now(),
        ])->save();
    }

    /** The worker gave up on the job, for example because it died while sending. */
    public function failed(?Throwable $failure): void
    {
        $delivery = NoticeDelivery::query()->find($this->deliveryId);

        if ($delivery?->email_status === DeliveryStatus::Waiting) {
            $delivery->forceFill([
                'email_status' => DeliveryStatus::Failed,
                'email_error' => self::describe($failure),
            ])->save();
        }
    }

    private function failedAttempt(NoticeDelivery $delivery, int $attempt, Throwable $failure): void
    {
        $error = self::describe($failure);
        $again = $attempt < self::ATTEMPTS && $this->job !== null && ! $this->job instanceof SyncJob;

        Log::warning("Notice #{$delivery->id} couldn't be emailed (attempt {$attempt} of ".self::ATTEMPTS.').', [
            'notice' => $delivery->notice->value,
            'error' => $error,
            'tries_again' => $again,
        ]);

        $delivery->forceFill([
            'email_status' => $again ? DeliveryStatus::Waiting : DeliveryStatus::Failed,
            'email_attempts' => $attempt,
            'email_error' => $error,
        ])->save();

        if ($again) {
            $this->release(self::RETRY_AFTER[$attempt - 1] ?? 600);
        }
    }

    private static function notSent(NoticeDelivery $delivery, string $why): void
    {
        $delivery->forceFill(['email_status' => DeliveryStatus::NotSent, 'email_error' => $why])->save();
    }

    /** What went wrong, short, for the record and the log. */
    private static function describe(?Throwable $failure): string
    {
        $what = $failure === null ? 'The queue gave up on it.' : class_basename($failure).': '.$failure->getMessage();

        return mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', $what)), 0, NoticeDelivery::MAX_ERROR_LENGTH, '…');
    }
}
