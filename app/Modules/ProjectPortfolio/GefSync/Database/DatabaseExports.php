<?php

namespace App\Modules\ProjectPortfolio\GefSync\Database;

use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidActivity;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidFeed;

/**
 * Reads GEF's project database export for a run (D21): the configured
 * country's projects, checked, by GEF project ID.
 *
 * - gef.org lists a few projects twice, row for row the same: the copy is
 *   ignored. Two different rows for one project refuse it, as does a row
 *   the normaliser refuses; the project still counts as seen, so it isn't
 *   taken for gone.
 * - A file without a single project in the country is refused: more likely
 *   a broken export than a country that lost every project at once.
 */
final readonly class DatabaseExports
{
    public function __construct(
        private DatabaseExportReader $reader,
        private GefDatabaseNormaliser $normaliser,
    ) {}

    /** @throws InvalidFeed */
    public function read(string $contents): ReadDatabaseExport
    {
        $file = $this->reader->read($contents);
        $projects = [];
        $seen = [];
        $refused = [];
        $warnings = [];

        foreach ($file->rows as $row) {
            try {
                $project = $this->normaliser->normalise($row);
            } catch (InvalidActivity $invalid) {
                $warnings[] = $invalid->getMessage();

                if ($invalid->gefProjectId !== null) {
                    $seen[$invalid->gefProjectId] = true;
                    $refused[$invalid->gefProjectId] = true;
                    unset($projects[$invalid->gefProjectId]);
                }

                continue;
            }

            if ($project === null) {
                continue;
            }

            $id = $project->gefProjectId;
            $seen[$id] = true;

            if (isset($refused[$id])) {
                continue;
            }

            if (! isset($projects[$id])) {
                $projects[$id] = $project;
            } elseif ($projects[$id]->source !== $project->source) {
                unset($projects[$id]);
                $refused[$id] = true;
                $warnings[] = "GEF project {$id} (row {$row->number}) was skipped: the export lists it twice, with different values.";
            }
        }

        if ($seen === []) {
            throw new InvalidFeed('It lists no projects in the configured country, so it is probably broken.');
        }

        return new ReadDatabaseExport($projects, array_map('strval', array_keys($seen)), count($file->rows), $warnings);
    }
}
