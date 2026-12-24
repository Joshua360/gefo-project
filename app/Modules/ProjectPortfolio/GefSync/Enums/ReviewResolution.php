<?php

namespace App\Modules\ProjectPortfolio\GefSync\Enums;

use App\Modules\IdentityAdministration\Audit\AuditEvent;

/** How an item in the review queue was closed (DC2). */
enum ReviewResolution: string
{
    /** GEF's value now shows, and any correction of the field is gone. */
    case AcceptedGef = 'accepted_gef';

    /** The portal keeps showing its value, kept as a correction beside GEF's. */
    case KeptOurs = 'kept_ours';

    /** A clerk checked a new project, and its cycle, against GEF's website. */
    case Confirmed = 'confirmed';

    /** An agency GEF names is one the portal knows: its IATI reference is recorded. */
    case AgencyLinked = 'agency_linked';

    /** An agency GEF names was added to the portal. */
    case AgencyAdded = 'agency_added';

    /** A clerk saw that a project left GEF's feed. It stays, flagged. */
    case Acknowledged = 'acknowledged';

    /** A later sync replaced the item: GEF changed its value again, or the question went away. */
    case Superseded = 'superseded';

    public function label(): string
    {
        return match ($this) {
            self::AcceptedGef => 'Accepted GEF’s value',
            self::KeptOurs => 'Kept our value',
            self::Confirmed => 'Confirmed',
            self::AgencyLinked => 'Linked to an agency',
            self::AgencyAdded => 'Agency added',
            self::Acknowledged => 'Acknowledged',
            self::Superseded => 'Replaced by a later sync',
        };
    }

    /** What the audit log calls the decision. The sync's own replacements aren't audited. */
    public function auditEvent(): ?AuditEvent
    {
        return match ($this) {
            self::AcceptedGef => AuditEvent::GefValueAccepted,
            self::KeptOurs => AuditEvent::GefValueKept,
            self::Confirmed => AuditEvent::GefProjectConfirmed,
            self::AgencyLinked => AuditEvent::GefAgencyLinked,
            self::AgencyAdded => AuditEvent::GefAgencyAdded,
            self::Acknowledged => AuditEvent::GefLeftFeedAcknowledged,
            self::Superseded => null,
        };
    }
}
