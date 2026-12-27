<?php

namespace App\Modules\ProjectPortfolio\GefSync\Sync;

use App\Modules\ProjectPortfolio\GefSync\Parsing\AgencyReference;
use App\Modules\ProjectPortfolio\Models\Agency;
use Illuminate\Support\Collection;

/**
 * Finds the agency GEF means: by its IATI organisation reference, or else by
 * one GEF agency whose code or name is exactly what GEF wrote. An agency found
 * by name gets GEF's reference recorded, so later runs match on it. GEF's
 * project database names agencies only, three of them its own way.
 */
final readonly class AgencyLookup
{
    /** GEF's project database's names for agencies the portal names otherwise, with their codes. */
    private const array DATABASE_NAMES = [
        'the world bank' => 'wb',
        'food and agriculture organization' => 'fao',
        'world wildlife fund - us chapter' => 'wwf-us',
    ];

    /** @param  Collection<int, Agency>  $agencies */
    private function __construct(private Collection $agencies) {}

    public static function fromDatabase(): self
    {
        return new self(Agency::query()->get());
    }

    public function find(AgencyReference $reference): ?Agency
    {
        if ($reference->ref !== null) {
            $byRef = $this->agencies->firstWhere('iati_org_ref', $reference->ref);

            if ($byRef instanceof Agency) {
                return $byRef;
            }
        }

        $labels = array_map('mb_strtolower', array_filter([$reference->name, $reference->ref], is_string(...)));
        $labels = [...$labels, ...array_values(array_intersect_key(self::DATABASE_NAMES, array_flip($labels)))];
        $matches = $this->agencies->filter(
            static fn (Agency $agency): bool => $agency->is_gef_agency
                && (in_array(mb_strtolower($agency->code), $labels, true) || in_array(mb_strtolower($agency->name), $labels, true)),
        );

        if ($matches->count() !== 1) {
            return null;
        }

        /** @var Agency $agency */
        $agency = $matches->first();

        if ($reference->ref !== null && $agency->iati_org_ref === null && $this->agencies->firstWhere('iati_org_ref', $reference->ref) === null) {
            $agency->iati_org_ref = $reference->ref;
            $agency->save();
        }

        return $agency;
    }
}
