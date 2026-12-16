<?php

namespace App\Shared\DTOs;

final readonly class PublicInsightData
{
    public function __construct(
        public string $id,
        public string $title,
        public string $summary,
        public string $sourceLabel,
        public ?string $projectGefId = null,
        public ?string $publishedAt = null,
        public bool $isDemonstration = false,
    ) {}
}
