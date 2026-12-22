<?php

namespace Database\Seeders;

use App\Modules\ProjectPortfolio\Models\Agency;
use Illuminate\Database\Seeder;

/**
 * The GEF's 18 partner agencies. Executing partners come from the GEF data
 * and from staff. IATI identifiers are left for the sync to fill in, from
 * the feed itself.
 */
final class AgencySeeder extends Seeder
{
    private const array GEF_AGENCIES = [
        'ADB' => 'Asian Development Bank',
        'AfDB' => 'African Development Bank',
        'BOAD' => 'West African Development Bank',
        'CAF' => 'Development Bank of Latin America and the Caribbean',
        'CI' => 'Conservation International',
        'DBSA' => 'Development Bank of Southern Africa',
        'EBRD' => 'European Bank for Reconstruction and Development',
        'FAO' => 'Food and Agriculture Organization of the United Nations',
        'FECO' => 'Foreign Environmental Cooperation Center, Ministry of Ecology and Environment of China',
        'FUNBIO' => 'Brazilian Biodiversity Fund',
        'IDB' => 'Inter-American Development Bank',
        'IFAD' => 'International Fund for Agricultural Development',
        'IUCN' => 'International Union for Conservation of Nature',
        'UNDP' => 'United Nations Development Programme',
        'UNEP' => 'United Nations Environment Programme',
        'UNIDO' => 'United Nations Industrial Development Organization',
        'WB' => 'World Bank',
        'WWF-US' => 'World Wildlife Fund (US)',
    ];

    public function run(): void
    {
        foreach (self::GEF_AGENCIES as $code => $name) {
            Agency::query()->updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'is_gef_agency' => true],
            );
        }
    }
}
