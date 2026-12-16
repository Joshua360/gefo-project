<?php

namespace App\Shared\DTOs;

final readonly class PublicProjectProgressData
{
    public function __construct(
        public string $gefId,
        public string $reportingPeriod,
        public ?string $implementationStatus,
        public string $summary,
        public array $milestones = [],
        public ?string $publishedAt = null,
        public bool $isDemonstration = false,
    ) {}
}
