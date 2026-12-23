<?php

namespace App\Modules\ProjectPortfolio\GefSync\Sync;

use App\Modules\ProjectPortfolio\Models\Cycle;
use Illuminate\Support\Collection;

/** Finds the GEF cycle a date falls in, from the cycles table, loaded once per run. */
final readonly class CycleLookup
{
    /** @param  Collection<int, Cycle>  $cycles */
    private function __construct(private Collection $cycles) {}

    public static function fromDatabase(): self
    {
        return new self(Cycle::query()->orderBy('starts_on')->get());
    }

    public function forDate(?string $date): ?Cycle
    {
        if ($date === null) {
            return null;
        }

        return $this->cycles->first(
            static fn (Cycle $cycle): bool => $cycle->starts_on->toDateString() <= $date && $date <= $cycle->ends_on->toDateString(),
        );
    }

    public function byCode(?string $code): ?Cycle
    {
        return $code === null ? null : $this->cycles->firstWhere('code', $code);
    }
}
