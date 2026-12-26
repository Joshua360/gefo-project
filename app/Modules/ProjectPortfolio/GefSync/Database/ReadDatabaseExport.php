<?php

namespace App\Modules\ProjectPortfolio\GefSync\Database;

/** What a run read from GEF's project database export. */
final readonly class ReadDatabaseExport
{
    /**
     * @param  array<string, GefDatabaseProject>  $projects  the country's usable projects, by GEF project ID
     * @param  list<string>  $gefProjectIds  every one of the country's projects in the file, usable or not
     * @param  list<string>  $warnings  the rows skipped, and why
     */
    public function __construct(
        public array $projects,
        public array $gefProjectIds,
        /** Every project in the file, all countries'. */
        public int $rows,
        public array $warnings,
    ) {}
}
