<?php

namespace App\Modules\IdentityAdministration\Http\Middleware;

use App\Models\User;
use App\Modules\IdentityAdministration\Access\StaffSessions;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs staff out after a period without requests (ST2: 30 minutes). The
 * public site keeps its own, longer session; this only runs on staff pages.
 */
final class SignOutIdleStaff
{
    /** The session key holding the time of the last staff request. */
    public const string LAST_SEEN = 'gef_staff.last_seen_at';

    public function __construct(
        private readonly StaffSessions $sessions,
        private readonly AuditTrail $audit,
        private readonly Repository $config,
    ) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $request->hasSession()) {
            $now = Date::now()->getTimestamp();
            $lastSeen = $request->session()->get(self::LAST_SEEN);
            $minutes = $this->idleMinutes();

            if (is_int($lastSeen) && $now - $lastSeen >= $minutes * 60) {
                $this->audit->record(AuditEvent::SignedOutIdle, $user, ['idle_minutes' => $minutes], $user);
                $this->sessions->endAndRedirect($request, "You were signed out after {$minutes} minutes without activity. Sign in again to carry on.");
            }

            $request->session()->put(self::LAST_SEEN, $now);
        }

        return $next($request);
    }

    private function idleMinutes(): int
    {
        $minutes = $this->config->get('gef_staff.idle_minutes');

        return is_int($minutes) && $minutes > 0 ? $minutes : 30;
    }
}
