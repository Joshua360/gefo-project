<?php

namespace App\Shared\Contracts;

use App\Shared\DTOs\PublicProjectProgressData;

interface PublicProjectProgress
{
    /** Return the latest publicly published revision, or null if unavailable. */
    public function latestForProject(string $gefId): ?PublicProjectProgressData;
}
