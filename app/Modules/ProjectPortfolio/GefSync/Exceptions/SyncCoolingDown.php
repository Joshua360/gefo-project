<?php

namespace App\Modules\ProjectPortfolio\GefSync\Exceptions;

use DateTimeInterface;
use RuntimeException;

/** Staff asked for a fetch too soon after the last one (O7). */
final class SyncCoolingDown extends RuntimeException
{
    public function __construct(public readonly DateTimeInterface $availableAt, string $message)
    {
        parent::__construct($message);
    }
}
