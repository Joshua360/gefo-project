<?php

namespace App\Modules\ProjectPortfolio\Enums;

/**
 * How a project's money counts in Kenya's totals, on the home page and the
 * dashboard (D21: J2, G3 and G4). KenyasPart decides it for each project.
 */
enum KenyaCount: string
{
    /** Kenya's alone: its amounts count in full. */
    case InFull = 'in_full';

    /** Shared with other countries, and GEF's IATI files give Kenya's share: that share of each amount counts. */
    case ByShare = 'by_share';

    /**
     * Shared with other countries, and GEF gives no share for Kenya: the
     * project is counted and listed apart with its whole grant, and left out
     * of the totals (G4).
     */
    case Apart = 'apart';

    /** A programme (PFD): its projects carry the money, so its own never counts (G3). */
    case Programme = 'programme';

    /** Whether the project's money counts in the totals. */
    public function counts(): bool
    {
        return $this === self::InFull || $this === self::ByShare;
    }

    public function label(): string
    {
        return match ($this) {
            self::InFull => 'In full',
            self::ByShare => 'By Kenya’s share',
            self::Apart => 'Listed apart, share unknown',
            self::Programme => 'Programme, never counted',
        };
    }

    /** @return array<string, string> each label by its value, for a filter */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
