<?php

namespace App\Modules\ProjectPortfolio\GefSync\Database;

/** GEF's project database export, read: one row per GEF project, every country's. */
final readonly class DatabaseExportFile
{
    /** @param  list<DatabaseExportRow>  $rows */
    public function __construct(public array $rows) {}
}
