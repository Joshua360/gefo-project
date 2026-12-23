<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * The data every environment needs, production included: cycles, agencies,
 * roles and permissions. It creates no users and is safe to run again:
 * php artisan db:seed --class=ReferenceDataSeeder --force
 */
final class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CycleSeeder::class,
            AgencySeeder::class,
            RolesAndPermissionsSeeder::class,
        ]);
    }
}
