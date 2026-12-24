<?php

namespace App\Modules\ProjectPortfolio\Support;

use App\Modules\ProjectPortfolio\Models\Project;

/** Links to GEF's own website, where staff check a project (DC2). */
final class GefWebsite
{
    private const string PROJECT_PAGE = 'https://www.thegef.org/projects-operations/projects/';

    /** The project's page on GEF's website, or null when its ID isn't one of GEF's numbers. */
    public static function projectPage(Project $project): ?string
    {
        return ctype_digit($project->gef_project_id)
            ? self::PROJECT_PAGE.$project->gef_project_id
            : null;
    }
}
