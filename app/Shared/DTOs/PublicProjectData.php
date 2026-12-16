<?php

namespace App\Shared\DTOs;

final readonly class PublicProjectData
{
    public function __construct(
        public string $gefId,
        public string $title,
        public string $cycle,
        public string $description,
        public array $focalAreas,
        public array $implementingAgencies,
        public string $approvalStage,
        public ?string $implementationStatus,
        public ?string $gefGrantUsd = null,
        public ?string $coFinancingUsd = null,
        public ?string $startDate = null,
        public ?string $endDate = null,
        public ?string $sourceAsOf = null,
    ) {}
}
