<?php

namespace Database\Factories;

use App\Modules\ProjectPortfolio\Enums\AgencyRole;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Projects start as drafts, as real ones do. Use published() for ones the
 * public may see.
 *
 * @extends Factory<Project>
 */
final class ProjectFactory extends Factory
{
    protected $model = Project::class;

    public function definition(): array
    {
        $start = fake()->dateTimeBetween('-8 years', 'now');

        return [
            'gef_project_id' => (string) fake()->unique()->numberBetween(1000, 99999),
            'source' => ProjectSource::Iati,
            'visibility' => ProjectVisibility::Draft,
            'cycle_id' => Cycle::factory(),
            'gef_title' => fake()->sentence(6),
            'gef_description' => fake()->paragraph(),
            'gef_stage' => ProjectStage::UnderImplementation,
            'gef_focal_areas' => ['Biodiversity'],
            'gef_grant_usd' => fake()->numberBetween(500, 20000).'000.00',
            'gef_co_financing_usd' => fake()->numberBetween(500, 60000).'000.00',
            'gef_start_date' => $start,
            'gef_end_date' => (clone $start)->modify('+5 years'),
            'gef_source_as_of' => '2026-10-20',
        ];
    }

    public function published(): self
    {
        return $this->state([
            'visibility' => ProjectVisibility::Published,
            'published_at' => now(),
        ]);
    }

    public function implementedBy(Agency $agency): self
    {
        return $this->hasAttached($agency, ['role' => AgencyRole::Implementing->value], 'agencies');
    }

    public function executedBy(Agency $agency): self
    {
        return $this->hasAttached($agency, ['role' => AgencyRole::Executing->value], 'agencies');
    }
}
