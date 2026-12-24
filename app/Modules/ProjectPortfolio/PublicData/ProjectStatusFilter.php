<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use App\Shared\DTOs\PublicProjectData;
use App\Shared\DTOs\PublicProjectFilterOptions;

/**
 * The implementation status filter. It reads the status from the public
 * data, because the status comes from the mapper until monitoring (F02)
 * stores it. Projects without one share the value "unavailable".
 */
final class ProjectStatusFilter
{
    public static function matches(PublicProjectData $project, ?string $status): bool
    {
        return $status === null || self::valueOf($project) === $status;
    }

    /** @return array<string, string> The project's choice, value => label. */
    public static function choiceOf(PublicProjectData $project): array
    {
        return [self::valueOf($project) => $project->implementationStatus ?? PublicProjectFilterOptions::NO_STATUS_LABEL];
    }

    private static function valueOf(PublicProjectData $project): string
    {
        return $project->implementationStatus ?? PublicProjectFilterOptions::NO_STATUS_VALUE;
    }
}
