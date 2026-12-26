<?php

namespace App\Modules\ProjectPortfolio\Enums;

/** The trust fund a GEF grant comes from, as GEF's project database names it (D21). */
enum FundingSource: string
{
    case GefTrustFund = 'gef_trust_fund';
    case Ldcf = 'ldcf';
    case Sccf = 'sccf';
    case Cbit = 'cbit';
    case Gbff = 'gbff';
    case Npif = 'npif';

    /** Several trust funds together. */
    case MultiTrustFund = 'multi_trust_fund';

    /** The fund GEF's export names, or null when the portal doesn't know it. */
    public static function fromExport(string $name): ?self
    {
        return match ($name) {
            'GEF Trust Fund' => self::GefTrustFund,
            'Least Developed Countries Fund' => self::Ldcf,
            'Special Climate Change Fund' => self::Sccf,
            'CBIT Trust Fund' => self::Cbit,
            'Global Biodiversity Framework Fund' => self::Gbff,
            'NPIF' => self::Npif,
            'Multi Trust Fund' => self::MultiTrustFund,
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::GefTrustFund => 'GEF Trust Fund',
            self::Ldcf => 'Least Developed Countries Fund (LDCF)',
            self::Sccf => 'Special Climate Change Fund (SCCF)',
            self::Cbit => 'Capacity-building Initiative for Transparency (CBIT) Trust Fund',
            self::Gbff => 'Global Biodiversity Framework Fund (GBFF)',
            self::Npif => 'Nagoya Protocol Implementation Fund (NPIF)',
            self::MultiTrustFund => 'Several trust funds',
        };
    }
}
