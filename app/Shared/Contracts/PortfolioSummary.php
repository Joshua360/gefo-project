<?php

namespace App\Shared\Contracts;

use App\Shared\DTOs\PortfolioSummaryData;

interface PortfolioSummary
{
    /** Aggregate only published public records; null funding means unavailable. */
    public function getSummary(): PortfolioSummaryData;
}
