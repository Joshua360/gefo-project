<?php

namespace App\Modules\ProjectPortfolio\GefSync\Running;

use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\Sleep;

/**
 * Makes sure only one GEF sync runs at a time, whichever way it started: the
 * command, the nightly schedule or a request from staff. It is a PostgreSQL
 * advisory lock, so it needs no Redis, and PostgreSQL frees it if the process
 * holding it dies.
 */
final readonly class SyncLock
{
    /** The two numbers that name this lock. Other advisory locks in the app must use others. */
    private const int LOCK_GROUP = 2026001;

    private const int LOCK_ID = 1;

    private const int POLL_SECONDS = 5;

    public function __construct(private ConnectionResolverInterface $db) {}

    /** Takes the lock, waiting up to $waitSeconds for another run to finish. */
    public function acquire(int $waitSeconds = 0): bool
    {
        $attemptsLeft = intdiv($waitSeconds, self::POLL_SECONDS);

        while (! $this->tryAcquire()) {
            if ($attemptsLeft-- <= 0) {
                return false;
            }

            Sleep::for(self::POLL_SECONDS)->seconds();
        }

        return true;
    }

    public function release(): void
    {
        $this->db->connection()->select('select pg_advisory_unlock(?, ?)', [self::LOCK_GROUP, self::LOCK_ID]);
    }

    private function tryAcquire(): bool
    {
        $result = $this->db->connection()->selectOne('select pg_try_advisory_lock(?, ?) as locked', [self::LOCK_GROUP, self::LOCK_ID]);

        return is_object($result) && ($result->locked ?? false) === true;
    }
}
