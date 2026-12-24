<?php

namespace App\Modules\IdentityAdministration\Audit;

/**
 * A record the audit log names in words in its "About" column, such as
 * "GEF sync run #12", instead of its class and ID. Modules implement it on
 * their own models, so the audit log needs no change for each new one.
 */
interface NamedInAuditLog
{
    public function auditName(): string;
}
