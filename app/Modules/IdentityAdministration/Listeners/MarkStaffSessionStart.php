<?php

namespace App\Modules\IdentityAdministration\Listeners;

use App\Modules\IdentityAdministration\Access\StaffSessions;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

/**
 * Records when the session signed in, so the super admin can end every
 * session someone has open (StaffSessions::revokeAll).
 */
final class MarkStaffSessionStart
{
    public function __construct(
        private readonly StaffSessions $sessions,
        private readonly Request $request,
    ) {}

    public function handle(Login $event): void
    {
        $this->sessions->markSignedIn($this->request);
    }
}
