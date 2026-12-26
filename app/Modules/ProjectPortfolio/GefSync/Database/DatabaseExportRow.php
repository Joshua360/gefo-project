<?php

namespace App\Modules\ProjectPortfolio\GefSync\Database;

/** One project's row in GEF's project database export, as text, before its values are checked. */
final readonly class DatabaseExportRow
{
    public function __construct(
        /** Its place in the file, the header being row 1. */
        public int $number,
        /** @var array<string, string> the columns the sync reads, by name */
        public array $values,
    ) {}

    public function value(string $column): string
    {
        return $this->values[$column] ?? '';
    }
}
