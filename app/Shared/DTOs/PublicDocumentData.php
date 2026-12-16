<?php

namespace App\Shared\DTOs;

final readonly class PublicDocumentData
{
    public function __construct(
        public string $id,
        public string $title,
        public ?string $projectGefId,
        public string $category,
        public ?string $publishedAt,
        public ?string $downloadUrl = null,
        public bool $isDemonstration = false,
    ) {}
}
