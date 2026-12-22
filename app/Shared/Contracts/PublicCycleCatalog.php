<?php

namespace App\Shared\Contracts;

use App\Shared\DTOs\PublicCycleData;

interface PublicCycleCatalog
{
    /**
     * Return every GEF funding cycle, oldest first, including cycles that
     * have no published project yet.
     *
     * @return list<PublicCycleData>
     */
    public function listCycles(): array;
}
