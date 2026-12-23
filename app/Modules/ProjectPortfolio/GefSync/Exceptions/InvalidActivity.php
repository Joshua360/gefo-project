<?php

namespace App\Modules\ProjectPortfolio\GefSync\Exceptions;

use RuntimeException;

/**
 * One activity in a file can't be used. The run skips it, records the reason
 * as a warning, and goes on with the others.
 */
final class InvalidActivity extends RuntimeException
{
    public function __construct(
        string $message,
        /** The activity's GEF project ID, when it could be read. */
        public readonly ?string $gefProjectId = null,
    ) {
        parent::__construct($message);
    }
}
