<?php

namespace App\Modules\ProjectPortfolio\Enums;

/** The kind of GEF project, as GEF's project database names it (D21). */
enum GefProjectType: string
{
    case FullSize = 'full_size';
    case MediumSize = 'medium_size';
    case EnablingActivity = 'enabling_activity';

    /**
     * A programme (Program Framework Document): its grant is the whole
     * programme's, which its own projects carry too (G3).
     */
    case Programme = 'programme';

    /** Funded by the Global Biodiversity Framework Fund. */
    case Gbff = 'gbff';

    /** The type GEF's export names, or null when the portal doesn't know it. */
    public static function fromExport(string $name): ?self
    {
        return match ($name) {
            'Full-size Project' => self::FullSize,
            'Medium-size Project' => self::MediumSize,
            'Enabling Activity' => self::EnablingActivity,
            'PFD' => self::Programme,
            'GBFF' => self::Gbff,
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::FullSize => 'Full-size project',
            self::MediumSize => 'Medium-size project',
            self::EnablingActivity => 'Enabling activity',
            self::Programme => 'Programme (PFD)',
            self::Gbff => 'GBFF project',
        };
    }
}
