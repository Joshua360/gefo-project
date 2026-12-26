<?php

namespace App\Modules\AnalyticsIntelligence\Star;

use App\Modules\ProjectPortfolio\Models\Cycle;

/**
 * One STAR cycle's figures for one reader (step 10e), in cents: the
 * allocation by focal area (null where it isn't entered), what the projects
 * the reader reaches have programmed, and how many of them lack STAR use.
 */
final readonly class StarCycleFigures
{
    /**
     * @param  array<string, int|null>  $allocated  by StarArea value
     * @param  array<string, int>  $programmed  by StarArea value
     */
    public function __construct(
        public Cycle $cycle,
        public array $allocated,
        public array $programmed,
        public int $projects,
        public int $notEntered,
    ) {}

    public function allocated(StarArea $area): ?int
    {
        return $this->allocated[$area->value] ?? null;
    }

    public function programmed(StarArea $area): int
    {
        return $this->programmed[$area->value] ?? 0;
    }

    /** What is left of the area's allocation; negative when more is programmed; null when it isn't entered. */
    public function remaining(StarArea $area): ?int
    {
        $allocated = $this->allocated($area);

        return $allocated === null ? null : $allocated - $this->programmed($area);
    }

    /** The whole allocation; null unless every area is entered. */
    public function allocatedTotal(): ?int
    {
        $total = 0;

        foreach (StarArea::cases() as $area) {
            $allocated = $this->allocated($area);

            if ($allocated === null) {
                return null;
            }

            $total += $allocated;
        }

        return $total;
    }

    public function programmedTotal(): int
    {
        return array_sum(array_map(fn (StarArea $area): int => $this->programmed($area), StarArea::cases()));
    }

    public function remainingTotal(): ?int
    {
        $allocated = $this->allocatedTotal();

        return $allocated === null ? null : $allocated - $this->programmedTotal();
    }
}
