<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimeEntry>
 */
class TimeEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startedAt = now()->startOfMinute();

        return [
            'work_date' => $startedAt->toDateString(),
            'started_at' => $startedAt,
            'ended_at' => $startedAt->copy()->addHour(),
            'is_break' => false,
            'task_id' => Task::factory(),
            'project_id' => fn (array $attributes) => Task::query()->find($attributes['task_id'])?->project_id ?? Project::factory(),
            'activity_id' => null,
            'activity_name' => '',
            'memo' => '',
        ];
    }

    public function open(): static
    {
        return $this->state(fn (array $attributes): array => [
            'ended_at' => null,
        ]);
    }

    public function break(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_break' => true,
            'task_id' => null,
            'project_id' => null,
            'activity_id' => null,
            'activity_name' => '',
        ]);
    }
}
