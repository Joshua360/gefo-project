<?php

namespace App\Modules\IdentityAdministration\Passwords;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * bcrypt reads only the first 72 bytes of a password, so a longer one would be
 * silently cut. Accented letters and emoji take more than one byte each.
 */
final class FitsBcrypt implements ValidationRule
{
    public const int MAX_BYTES = 72;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && strlen($value) > self::MAX_BYTES) {
            $fail('The :attribute is too long: use at most 72 characters, or fewer if it has accented letters or emoji.');
        }
    }
}
