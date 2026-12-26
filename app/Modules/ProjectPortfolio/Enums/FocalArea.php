<?php

namespace App\Modules\ProjectPortfolio\Enums;

/**
 * GEF's focal areas, by the names the public pages show and filter on
 * (PublicProjectData::$focalAreas). GEF's files don't carry them, so staff
 * set them from GEF's page for the project (step 10a). The database accepts
 * only these names (projects_focal_areas_valid); a new one needs a
 * migration as well as a case here.
 */
enum FocalArea: string
{
    case Biodiversity = 'Biodiversity';
    case ClimateChange = 'Climate Change';
    case InternationalWaters = 'International Waters';
    case LandDegradation = 'Land Degradation';
    case ChemicalsAndWaste = 'Chemicals & Waste';

    /**
     * Each name, keyed by itself, in the order the portal lists them.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $names = array_map(static fn (self $area): string => $area->value, self::cases());

        return array_combine($names, $names);
    }
}
