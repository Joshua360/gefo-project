<?php

namespace App\Modules\ProjectPortfolio\GefSync\Enums;

/** What a sync found about one project. */
enum SyncChangeKind: string
{
    /** A project new to the portal, created as a draft. */
    case NewProject = 'new_project';

    /** GEF changed one of the project's fields. */
    case FieldChanged = 'field_changed';

    /** GEF names an implementing agency the portal doesn't know. */
    case UnknownAgency = 'unknown_agency';

    /** The project is no longer in GEF's feed. It is flagged, never deleted. */
    case LeftFeed = 'left_feed';

    /** A project that had left GEF's feed is back. */
    case ReturnedToFeed = 'returned_to_feed';

    public function label(): string
    {
        return match ($this) {
            self::NewProject => 'New project',
            self::FieldChanged => 'GEF changed a field',
            self::UnknownAgency => 'Unknown agency',
            self::LeftFeed => 'Left GEF’s feed',
            self::ReturnedToFeed => 'Back in GEF’s feed',
        };
    }
}
