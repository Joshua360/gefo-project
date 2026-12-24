<?php

namespace App\Shared\Contracts;

use App\Shared\DTOs\PublicProjectData;
use App\Shared\DTOs\PublicProjectFilterOptions;
use App\Shared\DTOs\PublicProjectQuery;

interface PublicProjectSearch
{
    /**
     * Published projects that match every part of the query. With keywords,
     * the best match comes first; without, projects are sorted by title.
     * Drafts never appear, and nothing a visitor types causes an error.
     *
     * @return list<PublicProjectData>
     */
    public function search(PublicProjectQuery $query): array;

    /** The choices for each filter, from published projects only, with counts. */
    public function filterOptions(): PublicProjectFilterOptions;
}
