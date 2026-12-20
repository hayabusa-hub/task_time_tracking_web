<?php

namespace Database\Factories;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'name' => fake()->unique()->sentence(3),
            'planned_minutes' => null,
            'display_order' => 0,
            'status' => TaskStatus::InProgress,
        ];
    }

    public function notStarted(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TaskStatus::NotStarted,
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TaskStatus::Completed,
        ]);
    }
}
