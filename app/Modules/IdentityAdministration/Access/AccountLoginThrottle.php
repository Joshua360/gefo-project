<?php

namespace App\Modules\IdentityAdministration\Access;

use Illuminate\Cache\RateLimiter;

/**
 * Pauses sign-in for one email address after repeated failures, from any IP
 * address (ASVS L2): 10 failures within 15 minutes, then 15 minutes' wait.
 * Filament's own limit (5 tries a minute per address) still applies.
 *
 * It counts by the email that was typed, whether or not an account has it, so
 * the pause can't tell anyone which addresses have accounts.
 */
final class AccountLoginThrottle
{
    public const int MAX_FAILURES = 10;

    public const int WINDOW_SECONDS = 15 * 60;

    public const int LOCKOUT_SECONDS = 15 * 60;

    public function __construct(private readonly RateLimiter $limiter) {}

    public function isLockedOut(string $email): bool
    {
        return $this->limiter->tooManyAttempts($this->lockKey($email), 1);
    }

    public function secondsUntilUnlocked(string $email): int
    {
        return max(1, $this->limiter->availableIn($this->lockKey($email)));
    }

    /** Counts a failed sign-in. Returns true when this failure starts a lockout. */
    public function recordFailure(string $email): bool
    {
        if ($this->limiter->hit($this->failureKey($email), self::WINDOW_SECONDS) < self::MAX_FAILURES) {
            return false;
        }

        $this->limiter->clear($this->failureKey($email));
        $this->limiter->hit($this->lockKey($email), self::LOCKOUT_SECONDS);

        return true;
    }

    /** After a successful sign-in, earlier failures no longer count. */
    public function clearFailures(string $email): void
    {
        $this->limiter->clear($this->failureKey($email));
    }

    private function failureKey(string $email): string
    {
        return 'staff-login-failures:'.hash('sha256', EmailAddress::normalise($email));
    }

    private function lockKey(string $email): string
    {
        return 'staff-login-locked:'.hash('sha256', EmailAddress::normalise($email));
    }
}
