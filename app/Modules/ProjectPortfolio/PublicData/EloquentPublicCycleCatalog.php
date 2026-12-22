<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Shared\Contracts\PublicCycleCatalog;
use App\Shared\DTOs\PublicCycleData;

/** The GEF funding cycles, read from the database. */
final class EloquentPublicCycleCatalog implements PublicCycleCatalog
{
    public function listCycles(): array
    {
        return Cycle::query()
            ->orderBy('starts_on')
            ->orderBy('code')
            ->get(['code', 'name'])
            ->map(static fn (Cycle $cycle): PublicCycleData => new PublicCycleData(code: $cycle->code, name: $cycle->name))
            ->values()
            ->all();
    }
}
