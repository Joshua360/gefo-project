<?php

namespace Database\Seeders;

use App\Modules\ProjectPortfolio\Models\Cycle;
use Illuminate\Database\Seeder;

/**
 * The GEF funding cycles. Each replenishment runs over four GEF financial
 * years, from 1 July to 30 June. The data focal confirms these dates in
 * Phase 0 (O4), the pilot phase's start date in particular.
 */
final class CycleSeeder extends Seeder
{
    public function run(): void
    {
        $cycles = [['PILOT', 'Pilot phase', '1991-07-01', '1994-06-30']];

        foreach (range(1, 9) as $number) {
            $startYear = 1994 + 4 * ($number - 1);
            $cycles[] = ["GEF-{$number}", "GEF-{$number}", "{$startYear}-07-01", ($startYear + 4).'-06-30'];
        }

        foreach ($cycles as [$code, $name, $startsOn, $endsOn]) {
            Cycle::query()->updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'starts_on' => $startsOn, 'ends_on' => $endsOn],
            );
        }
    }
}
