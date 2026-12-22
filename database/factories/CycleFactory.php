<?php

namespace Database\Factories;

use App\Modules\ProjectPortfolio\Models\Cycle;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Cycle> */
final class CycleFactory extends Factory
{
    protected $model = Cycle::class;

    public function definition(): array
    {
        $code = fake()->unique()->bothify('TEST-####');
        $start = fake()->dateTimeBetween('-30 years', '-1 year');

        return [
            'code' => $code,
            'name' => $code,
            'starts_on' => $start,
            'ends_on' => (clone $start)->modify('+4 years'),
        ];
    }
}
