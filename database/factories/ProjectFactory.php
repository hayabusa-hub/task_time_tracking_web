<?php

namespace Database\Factories;

use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'display_order' => 0,
            'unused' => false,
        ];
    }

    public function unused(): static
    {
        return $this->state(fn (array $attributes): array => [
            'unused' => true,
        ]);
    }
}
