<?php

namespace App\Modules\ProjectPortfolio\GefSync\Reconciliation;

/** One line of the reconciliation report. */
final readonly class ReconciledProject
{
    public function __construct(
        public string $gefProjectId,
        /** Null for a project in GEF's feed that the portal doesn't have. */
        public ?string $title,
        /** iati or manual; null when the portal doesn't have the project. */
        public ?string $source,
        /** draft or published; null when the portal doesn't have the project. */
        public ?string $visibility,
        public string $note,
    ) {}
}
