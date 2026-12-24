<?php

namespace App\Modules\IdentityAdministration\Access;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;

/**
 * Staff sessions: when each began, ending them all for one person, and ending
 * the current one with a reason for the login page.
 *
 * Ending someone's sessions doesn't depend on the session driver: each session
 * remembers when it began, and EnsureStaffIsActive ends any that began before
 * the account's sessions_revoked_at.
 */
final class StaffSessions
{
    /** The session key that tells the login page why someone was signed out. */
    public const string SIGNED_OUT_REASON = 'gef_staff.signed_out_reason';

    /** When this session signed in, in microseconds since 1970. */
    public const string SIGNED_IN_AT = 'gef_staff.signed_in_at';

    public function __construct(private readonly AuthFactory $auth) {}

    public function markSignedIn(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->put(self::SIGNED_IN_AT, (int) Date::now()->format('Uu'));
        }
    }

    /** Every session the person has open ends at its next request. */
    public function revokeAll(User $user): void
    {
        $user->forceFill(['sessions_revoked_at' => Date::now()])->saveQuietly();
    }

    /**
     * Whether this request's session began before the person's sessions were
     * ended. The column keeps whole seconds, so a session that began in the
     * same second counts as ended: the person signs in once more, never the
     * other way round. A session that never recorded its start counts as
     * ended too.
     */
    public function wasRevoked(User $user, Request $request): bool
    {
        $revokedAt = $user->sessions_revoked_at;

        if ($revokedAt === null) {
            return false;
        }

        $signedInAt = $request->hasSession() ? $request->session()->get(self::SIGNED_IN_AT) : null;

        return ! is_int($signedInAt) || $signedInAt < ($revokedAt->getTimestamp() + 1) * 1_000_000;
    }

    /**
     * Signs the current user out, starts a fresh session holding only the
     * reason, and throws, so nothing after the caller runs for this request.
     */
    public function endAndRedirect(Request $request, string $reason): never
    {
        $this->auth->guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->flash(self::SIGNED_OUT_REASON, $reason);
        }

        throw new AuthenticationException($reason, ['web'], $this->loginUrl());
    }

    public function loginUrl(): string
    {
        return (string) Filament::getPanel('admin')->getLoginUrl();
    }
}
