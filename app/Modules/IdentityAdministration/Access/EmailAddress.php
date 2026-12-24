<?php

namespace App\Modules\IdentityAdministration\Access;

/**
 * Staff email addresses are stored in lower case, so "Ict.Officer@…" and
 * "ict.officer@…" are the same account at sign-in, reset and invitation.
 */
final class EmailAddress
{
    public static function normalise(mixed $email): string
    {
        return is_string($email) ? mb_strtolower(trim($email)) : '';
    }
}
