<?php

namespace App\Shared\Contracts;

use App\Shared\DTOs\PortfolioSummaryData;

interface PortfolioSummary
{
    /**
     * Aggregate only published public records, counting Kenya's money once
     * (PortfolioSummaryData says how); null funding means unavailable.
     */
    public function getSummary(): PortfolioSummaryData;
}
