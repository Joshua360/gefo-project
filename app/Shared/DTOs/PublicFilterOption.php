<?php

namespace App\Shared\DTOs;

final readonly class PublicFilterOption
{
    public function __construct(
        /** Goes back in PublicProjectQuery, such as UNDP. */
        public string $value,
        /** Shown to visitors, such as United Nations Development Programme. */
        public string $label,
        /** How many published projects have this value. */
        public int $projectCount,
    ) {}
}
