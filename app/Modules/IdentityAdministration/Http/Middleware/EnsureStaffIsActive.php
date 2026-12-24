<?php

namespace App\Modules\IdentityAdministration\Http\Middleware;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\StaffSessions;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A deactivated account's open sessions end at its next request (SA1), and so
 * do sessions the super admin ended, for example by resetting the person's
 * two-factor (SA2). The account is read again on every request, so this needs
 * no session list.
 */
final class EnsureStaffIsActive
{
    public function __construct(
        private readonly StaffSessions $sessions,
        private readonly AuditTrail $audit,
    ) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isDeactivated()) {
            $this->audit->record(AuditEvent::SignedOutDeactivated, $user, causer: $user);
            $this->sessions->endAndRedirect($request, 'This account has been deactivated. Ask the super admin if you think this is a mistake.');
        }

        if ($user instanceof User && $this->sessions->wasRevoked($user, $request)) {
            $this->audit->record(AuditEvent::SignedOutRevoked, $user, causer: $user);
            $this->sessions->endAndRedirect($request, 'The super admin changed how this account signs in, so you were signed out. Sign in again to carry on.');
        }

        return $next($request);
    }
}
