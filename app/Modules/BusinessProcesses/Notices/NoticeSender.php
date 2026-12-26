<?php

namespace App\Modules\BusinessProcesses\Notices;

use App\Models\User;
use App\Modules\BusinessProcesses\Enums\DeliveryStatus;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\BusinessProcesses\Models\NoticeDelivery;
use App\Modules\IdentityAdministration\Notifications\MailDelivery;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification as PanelNotice;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends one notice to each person (step 9d): into their bell in the admin
 * panel (J2), and by email, which a queued job sends. Each copy is recorded
 * in notice_deliveries, with what happened to it (TOR M09-003). Deactivated
 * accounts get nothing. A failure is recorded and logged, never thrown, so
 * a notice can't fail or undo what it is about.
 */
final readonly class NoticeSender
{
    public const string NO_EMAIL = 'Email isn’t set up on this server (MAIL_MAILER).';

    public function __construct(
        private MailDelivery $mail,
        private Dispatcher $bus,
    ) {}

    /**
     * @param  iterable<User>  $recipients
     * @param  CarbonImmutable|null  $digestOn  for a digest: the day it is for; one of each kind per person per day
     * @return list<NoticeDelivery> the copies sent; a digest someone had already is left out
     */
    public function send(Notice $notice, iterable $recipients, ?ApprovalItem $item = null, ?CarbonImmutable $digestOn = null): array
    {
        $sent = [];

        foreach ($recipients as $user) {
            if ($user->isDeactivated()) {
                continue;
            }

            try {
                $delivery = $this->sendTo($notice, $user, $item, $digestOn);
            } catch (Throwable $failure) {
                report($failure);

                continue;
            }

            if ($delivery !== null) {
                $sent[] = $delivery;
            }
        }

        return $sent;
    }

    private function sendTo(Notice $notice, User $user, ?ApprovalItem $item, ?CarbonImmutable $digestOn): ?NoticeDelivery
    {
        $delivery = new NoticeDelivery;
        $delivery->forceFill([
            'notice' => $notice->type,
            'user_id' => $user->getKey(),
            'approval_item_id' => $item?->getKey(),
            'subject' => $notice->subject(),
            'body' => $notice->body(),
            'url' => $notice->url,
            'email_status' => $notice->email ? ($this->mail->isSetUp() ? DeliveryStatus::Waiting : DeliveryStatus::NotSent) : null,
            'email_error' => $notice->email && ! $this->mail->isSetUp() ? self::NO_EMAIL : null,
            'digest_on' => $digestOn?->toDateString(),
        ]);

        if ($notice->inApp) {
            $delivery->in_app_status = $this->putInBell($notice, $user);
        }

        try {
            // Its own savepoint: a digest that went already must not spoil an enclosing transaction.
            DB::transaction(static fn (): bool => $delivery->save());
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        if ($delivery->email_status === DeliveryStatus::Waiting) {
            $this->bus->dispatch(new SendNoticeEmail($delivery->id));
        }

        return $delivery;
    }

    /** Writes the bell's copy at once: Filament would otherwise queue it. */
    private function putInBell(Notice $notice, User $user): DeliveryStatus
    {
        $panelNotice = PanelNotice::make()
            // The bell shows HTML: the text is escaped, so it shows as typed.
            ->title(e($notice->subject()))
            ->body(nl2br(e($notice->body()), false))
            ->icon($notice->type->icon())
            ->iconColor($notice->type->color())
            ->actions($notice->url === null ? [] : [
                Action::make('open')
                    ->label($notice->type->actionLabel())
                    ->url($notice->url)
                    ->markAsRead(),
            ]);

        try {
            DB::transaction(static fn () => $user->notifyNow($panelNotice->toDatabase()));
        } catch (Throwable $failure) {
            Log::warning("A notice couldn't be put in user #{$user->id}'s bell.", ['notice' => $notice->type->value, 'error' => $failure->getMessage()]);

            return DeliveryStatus::Failed;
        }

        return DeliveryStatus::Sent;
    }
}
