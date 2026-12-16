<?php

namespace App\Shared\Contracts;

use App\Shared\DTOs\PublicProjectData;

interface PublicProjectCatalog
{
    /**
     * Return only published, publicly accessible projects.
     *
     * @return list<PublicProjectData>
     */
    public function listPublished(
        ?string $search = null,
        ?string $cycle = null
    ): array;

    public function findPublishedByGefId(
        string $gefId
    ): ?PublicProjectData;
}
