<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use App\Shared\Contracts\PublicProjectProgress;
use App\Shared\DTOs\PublicProjectProgressData;

/** No progress reports are published until monitoring (F02) is built. */
final class NoPublishedProgress implements PublicProjectProgress
{
    public function latestForProject(string $gefId): ?PublicProjectProgressData
    {
        return null;
    }
}
