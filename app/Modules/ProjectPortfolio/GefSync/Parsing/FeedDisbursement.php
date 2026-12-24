<?php

namespace App\Modules\ProjectPortfolio\GefSync\Parsing;

/**
 * A payment GEF lists for a project: one disbursement transaction, in US
 * dollars. A negative amount reverses an earlier payment.
 */
final readonly class FeedDisbursement
{
    public function __construct(
        public string $date,
        /** Decimal, with two places, such as "368307.00" or "-2339893.00". */
        public string $amountUsd,
    ) {}
}
