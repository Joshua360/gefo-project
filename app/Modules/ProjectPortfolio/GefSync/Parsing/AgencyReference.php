<?php

namespace App\Modules\ProjectPortfolio\GefSync\Parsing;

/** An agency as GEF names it: an IATI organisation reference, a name, or both. */
final readonly class AgencyReference
{
    public function __construct(
        public ?string $ref,
        public ?string $name,
    ) {}

    /** @return array{ref: ?string, name: ?string} */
    public function toArray(): array
    {
        return ['ref' => $this->ref, 'name' => $this->name];
    }
}
