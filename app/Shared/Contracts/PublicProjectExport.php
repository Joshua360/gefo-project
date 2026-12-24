<?php

namespace App\Shared\Contracts;

use App\Shared\DTOs\PublicProjectQuery;
use Closure;

interface PublicProjectExport
{
    /**
     * The projects search() returns for this query, in the same order, as
     * a CSV file. Echo the pieces in order; the file ends when they do.
     * Given $projectUrl, which turns a GEF ID into the project's public
     * page, the file gains a "Portal page" column.
     *
     * @param  (Closure(string): string)|null  $projectUrl
     * @return iterable<string>
     */
    public function csv(PublicProjectQuery $query, ?Closure $projectUrl = null): iterable;
}
