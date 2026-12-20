<?php

namespace Database\Factories;

use App\Models\Activity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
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
