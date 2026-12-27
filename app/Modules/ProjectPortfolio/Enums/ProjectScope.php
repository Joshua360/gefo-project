<?php

namespace App\Modules\ProjectPortfolio\Enums;

/**
 * Whether a project is Kenya's alone or shared with other countries, from
 * the countries GEF's project database lists for it (D21).
 */
enum ProjectScope: string
{
    /** Kenya is the only country GEF lists. */
    case National = 'national';

    /** Kenya and other countries, without "Global". */
    case Regional = 'regional';

    /** GEF marks it "Global". */
    case Global = 'global';

    /**
     * A project's scope: GEF's, from its project database. For a project the
     * database doesn't list, such as one only GEF's IATI files have or one
     * entered by hand, regional when the IATI files give Kenya only part of
     * it, and otherwise national (J1's default).
     *
     * @param  string|null  $kenyaSharePercent  Kenya's share from GEF's IATI files ("7.6923")
     */
    public static function of(?self $gef, ?string $kenyaSharePercent): self
    {
        if ($gef !== null) {
            return $gef;
        }

        return $kenyaSharePercent !== null && bccomp($kenyaSharePercent, '100', 4) < 0 ? self::Regional : self::National;
    }

    public function label(): string
    {
        return match ($this) {
            self::National => 'National',
            self::Regional => 'Regional',
            self::Global => 'Global',
        };
    }
}
