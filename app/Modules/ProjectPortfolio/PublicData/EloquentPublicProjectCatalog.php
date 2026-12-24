<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use App\Modules\ProjectPortfolio\Models\Project;
use App\Shared\Contracts\PublicProjectCatalog;
use App\Shared\DTOs\PublicProjectData;
use App\Shared\DTOs\PublicProjectQuery;

/** The public project list, read from the database. Drafts never leave it. */
final class EloquentPublicProjectCatalog implements PublicProjectCatalog
{
    /**
     * The search class itself, not the PublicProjectSearch contract: where
     * sample data is bound, the contract searches that instead.
     */
    public function __construct(
        private readonly EloquentPublicProjectSearch $search,
        private readonly PublicProjectMapper $mapper,
    ) {}

    public function listPublished(?string $search = null, ?string $cycle = null): array
    {
        return $this->search->search(new PublicProjectQuery(text: $search, cycle: $cycle));
    }

    public function findPublishedByGefId(string $gefId): ?PublicProjectData
    {
        $project = Project::query()->published()->with(PublicProjectMapper::RELATIONS)->where('gef_project_id', $gefId)->first();

        return $project === null ? null : $this->mapper->toData($project);
    }
}
