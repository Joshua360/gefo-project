<?php

namespace App\Modules\IdentityAdministration\Audit;

use Illuminate\Database\Eloquent\Model;

/**
 * The platform's audit log (F07). Modules record what happened through this
 * interface, not through the logging package, so the IP address, browser and
 * the "no secrets" rule are applied the same way everywhere.
 */
interface AuditTrail
{
    /**
     * @param  Model|null  $subject  who or what it happened to
     * @param  array<string, mixed>  $details  facts worth keeping; never passwords, codes or tokens
     * @param  Model|null  $causer  who did it; the signed-in user when left out
     */
    public function record(AuditEvent $event, ?Model $subject = null, array $details = [], ?Model $causer = null): void;
}
