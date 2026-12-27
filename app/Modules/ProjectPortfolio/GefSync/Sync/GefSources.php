<?php

namespace App\Modules\ProjectPortfolio\GefSync\Sync;

use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExportSource;
use App\Modules\ProjectPortfolio\GefSync\Database\GefDatabaseProject;
use App\Modules\ProjectPortfolio\GefSync\Parsing\GefActivity;
use InvalidArgumentException;

/**
 * What GEF's two sources say of one of Kenya's projects (D21): its IATI
 * activity, its row in GEF's project database export, or both, matched on
 * the GEF project ID. Where both give a field, IATI's value wins (G6): it is
 * GEF's fuller record of the project.
 */
final readonly class GefSources
{
    public function __construct(
        public string $gefProjectId,
        public ?GefActivity $activity,
        public ?GefDatabaseProject $database,
    ) {
        if ($activity === null && $database === null) {
            throw new InvalidArgumentException("GEF project {$gefProjectId} needs at least one of GEF's sources.");
        }

        if (($activity !== null && $activity->gefProjectId !== $gefProjectId) || ($database !== null && $database->gefProjectId !== $gefProjectId)) {
            throw new InvalidArgumentException("GEF's sources for GEF project {$gefProjectId} describe another project.");
        }
    }

    public function title(): string
    {
        return $this->activity !== null ? $this->activity->title : (string) $this->database?->title;
    }

    /** Null when only GEF's database lists the project and GEF hasn't approved its concept yet (G2). */
    public function stage(): ?ProjectStage
    {
        return $this->activity !== null ? $this->activity->stage : $this->database?->stage;
    }

    public function grantUsd(): ?string
    {
        return $this->activity !== null ? $this->activity->grantUsd : $this->database?->grantUsd;
    }

    /** The source the project's record comes from: the IATI file's name, or "database". */
    public function feed(): string
    {
        return $this->activity !== null ? $this->activity->feed : DatabaseExportSource::KEY;
    }
}
