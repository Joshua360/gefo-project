<?php

namespace App\Modules\IdentityAdministration\Filament\Pages\Auth;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\EmailAddress;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\IdentityAdministration\Notifications\MailDelivery;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Timebox;
use SensitiveParameter;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * "Forgot password". Filament's page says when an email has no account; this
 * one always gives the same answer, in the same time, and clears the form,
 * whoever the email belongs to (ASVS L2). A link is sent only to someone who
 * has joined and may still use the panel, and only by email: where this
 * server can't send email, no link is made, so none lands in the log.
 */
final class RequestStaffPasswordReset extends RequestPasswordReset
{
    #[Exposed]
    public function request(): void
    {
        try {
            $this->rateLimit(2);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return;
        }

        $email = EmailAddress::normalise($this->form->getState()['email'] ?? null);

        app(Timebox::class)->call(
            fn () => $this->sendLinkIfAllowed($email),
            (int) config('auth.timebox_duration', 200_000),
        );

        $this->getSentNotification(Password::RESET_LINK_SENT)->send();
        $this->form->fill();
    }

    /** Says nothing about whether the email has an account. */
    protected function getSentNotification(string $status): Notification
    {
        return Notification::make()
            ->title('Check your email')
            ->body('If this email belongs to a staff account, a link to reset its password is on its way. The link works for 60 minutes.')
            ->success();
    }

    private function sendLinkIfAllowed(string $email): void
    {
        $broker = Password::broker(Filament::getAuthPasswordBroker());
        $user = ($broker instanceof PasswordBroker && $email !== '') ? $broker->getUser(['email' => $email]) : null;

        if (! $user instanceof User || ! $user->hasJoined() || ! $user->canAccessPanel(Filament::getCurrentOrDefaultPanel())) {
            return;
        }

        if (! app(MailDelivery::class)->isSetUp()) {
            Log::warning('A staff member asked to reset their password, but this server can’t send email, so no reset link was made.', ['user_id' => $user->id]);

            return;
        }

        try {
            $status = $broker->sendResetLink(['email' => $user->email], static function (User $user, #[SensitiveParameter] string $token): void {
                $notification = app(ResetPasswordNotification::class, ['token' => $token]);
                $notification->url = Filament::getResetPasswordUrl($token, $user);
                $user->notify($notification);
            });
        } catch (UniqueConstraintViolationException) {
            // Another request for this email created a token first, and its link is on the way.
            return;
        } catch (TransportExceptionInterface $failure) {
            // The email is queued, so this happens only where the queue runs
            // jobs at once. The page answers as always; the unsent link goes,
            // so that asking again isn't held back by the broker's throttle.
            report($failure);
            $broker->deleteToken($user);

            return;
        }

        if ($status === Password::RESET_LINK_SENT) {
            app(AuditTrail::class)->record(AuditEvent::PasswordResetRequested, $user);
        }
    }
}
