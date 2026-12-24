<?php

namespace App\Modules\IdentityAdministration\Filament\Pages\Auth;

use App\Modules\IdentityAdministration\Access\AccountLoginThrottle;
use App\Modules\IdentityAdministration\Access\EmailAddress;
use App\Modules\IdentityAdministration\Access\StaffSessions;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use SensitiveParameter;

/**
 * The one staff login (step 5, decision 1). Filament's login already gives the
 * same answer, in the same time, for known and unknown emails, limits each
 * address to 5 tries a minute and asks for the two-factor code. This adds:
 *
 * - a limit per account, from any address (see AccountLoginThrottle)
 * - no "remember me": staff sessions end after 30 idle minutes (ST2)
 * - emails compared in lower case
 * - the reason someone was signed out, when they were
 */
final class StaffLogin extends Login
{
    #[Unexposed]
    public function mount(): void
    {
        parent::mount();

        $reason = session()->get(StaffSessions::SIGNED_OUT_REASON);

        if (is_string($reason) && $reason !== '') {
            Notification::make()->title($reason)->warning()->persistent()->send();
        }
    }

    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        $throttle = app(AccountLoginThrottle::class);
        $email = EmailAddress::normalise($this->data['email'] ?? null);

        if ($email !== '' && ! $this->isSubmittingMultiFactorChallenge() && $throttle->isLockedOut($email)) {
            $this->getRateLimitedNotification(new TooManyRequestsException(
                self::class,
                'authenticate',
                (string) request()->ip(),
                $throttle->secondsUntilUnlocked($email),
            ))?->send();

            return null;
        }

        return parent::authenticate();
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        return [
            'email' => EmailAddress::normalise($data['email'] ?? null),
            'password' => $data['password'] ?? null,
        ];
    }
}
