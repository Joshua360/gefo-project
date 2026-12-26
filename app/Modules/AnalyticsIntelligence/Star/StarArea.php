<?php

namespace App\Modules\AnalyticsIntelligence\Star;

use App\Modules\ProjectPortfolio\Enums\FocalArea;

/**
 * The focal areas STAR allocates (step 10e, S11): Biodiversity, Climate
 * Change and Land Degradation. International Waters and Chemicals & Waste
 * are funded outside STAR. Each has its own column in star_allocations and
 * star_uses.
 */
enum StarArea: string
{
    case Biodiversity = 'biodiversity';
    case ClimateChange = 'climate_change';
    case LandDegradation = 'land_degradation';

    public function focalArea(): FocalArea
    {
        return match ($this) {
            self::Biodiversity => FocalArea::Biodiversity,
            self::ClimateChange => FocalArea::ClimateChange,
            self::LandDegradation => FocalArea::LandDegradation,
        };
    }

    public function label(): string
    {
        return $this->focalArea()->value;
    }

    /** The column that holds the amount, in USD: "biodiversity_usd". */
    public function column(): string
    {
        return "{$this->value}_usd";
    }

    public static function fromFocalArea(FocalArea $area): ?self
    {
        foreach (self::cases() as $starArea) {
            if ($starArea->focalArea() === $area) {
                return $starArea;
            }
        }

        return null;
    }
}
