<?php

namespace App\Modules\IdentityAdministration\Passwords;

use Illuminate\Validation\Rules\Password;

/**
 * The staff password rule (ST1, NIST SP 800-63B): at least 12 characters, at
 * most 72 bytes, not on Have I Been Pwned's list of breached passwords. No
 * required mix of symbols and no expiry. Filament's reset, profile and our
 * invitation pages all use it through Password::default().
 */
final class StaffPasswordRules
{
    public const int MIN_LENGTH = 12;

    public static function make(): Password
    {
        return Password::min(self::MIN_LENGTH)
            ->uncompromised()
            ->rules([new FitsBcrypt]);
    }
}
