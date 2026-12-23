<?php

namespace Database\Factories;

use App\Modules\ProjectPortfolio\Models\Agency;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Agency> */
final class AgencyFactory extends Factory
{
    protected $model = Agency::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('AG-####'),
            'name' => fake()->unique()->company(),
            'iati_org_ref' => null,
            'is_gef_agency' => false,
        ];
    }
}
