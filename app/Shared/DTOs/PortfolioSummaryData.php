<?php

namespace App\Shared\DTOs;

final readonly class PortfolioSummaryData
{
    public function __construct(
        public int $projectCount,
        public int $representedCycleCount,
        public ?string $gefGrantUsd,
        public ?string $coFinancingUsd,
        public ?string $sourceAsOf = null,
        public bool $isDemonstration = false,
    ) {}
}
