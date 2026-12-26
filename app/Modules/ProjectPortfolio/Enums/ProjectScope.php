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

    public function label(): string
    {
        return match ($this) {
            self::National => 'National',
            self::Regional => 'Regional',
            self::Global => 'Global',
        };
    }
}
