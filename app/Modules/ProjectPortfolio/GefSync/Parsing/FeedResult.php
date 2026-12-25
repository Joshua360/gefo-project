<?php

namespace App\Modules\ProjectPortfolio\GefSync\Parsing;

/**
 * One result GEF lists for a project, for one period: for GEF's newer
 * projects, a GEF core indicator with its target and GEF's actual. A value
 * GEF doesn't give is null, never zero.
 */
final readonly class FeedResult
{
    public function __construct(
        /** What is measured, such as "Area of land and ecosystems under restoration". */
        public string $indicator,
        /** What it is counted in, such as "Hectares". */
        public ?string $unit,
        public ?string $periodStart,
        public ?string $periodEnd,
        /** Decimal, with four places, such as "1600.0000". */
        public ?string $target,
        public ?string $actual,
    ) {}

    /**
     * Its values in a fixed order, as the sync log keeps them.
     *
     * @return list<string|null>
     */
    public function values(): array
    {
        return [$this->indicator, $this->unit, $this->periodStart, $this->periodEnd, $this->target, $this->actual];
    }
}
