<?php

namespace App\Modules\ProjectPortfolio\Enums;

/** Where a project is in the GEF project cycle, as the GEF reports it. */
enum ProjectStage: string
{
    case ConceptApproved = 'concept_approved';
    case ProjectApproved = 'project_approved';
    case UnderImplementation = 'under_implementation';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /** The wording the public pages show. */
    public function label(): string
    {
        return match ($this) {
            self::ConceptApproved => 'Concept approved',
            self::ProjectApproved => 'Project approved',
            self::UnderImplementation => 'Under implementation',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }
}
