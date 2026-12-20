<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Activity;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Tracking\WorkDayService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class WorkDayServiceTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_starting_a_task_creates_one_open_entry(): void
    {
        $this->travelTo('2026-12-20 09:15:30');
        $task = Task::factory()->create();

        $entry = app(WorkDayService::class)->startTask($task, '調査');

        $this->assertSame('2026-12-20', $entry->work_date->toDateString());
        $this->assertSame('2026-12-20 09:15:00', $entry->started_at->format('Y-m-d H:i:s'));
        $this->assertNull($entry->ended_at);
        $this->assertSame('調査', $entry->memo);
        $this->assertSame(1, TimeEntry::query()->whereNull('ended_at')->count());
    }

    public function test_starting_another_task_closes_the_open_entry(): void
    {
        $this->travelTo('2026-12-20 09:15:00');
        $first = Task::factory()->create();
        $second = Task::factory()->create();
        $service = app(WorkDayService::class);

        $service->startTask($first);
        $this->travelTo('2026-12-20 10:00:00');
        $service->startTask($second);

        $closed = TimeEntry::query()->where('task_id', $first->id)->first();
        $this->assertSame('2026-12-20 10:00:00', $closed?->ended_at?->format('Y-m-d H:i:s'));
        $this->assertSame(1, TimeEntry::query()->whereNull('ended_at')->count());
    }

    public function test_starting_a_not_started_task_marks_it_in_progress(): void
    {
        $this->travelTo('2026-12-20 09:00:00');
        $task = Task::factory()->notStarted()->create();

        app(WorkDayService::class)->startTask($task);

        $this->assertSame(TaskStatus::InProgress, $task->fresh()->status);
    }

    public function test_break_is_excluded_from_project_work(): void
    {
        $this->travelTo('2026-12-20 09:00:00');
        $task = Task::factory()->create();
        $service = app(WorkDayService::class);

        $service->startTask($task);
        $this->travelTo('2026-12-20 10:00:00');
        $service->startBreak();
        $this->travelTo('2026-12-20 10:30:00');
        $service->endWorkDay();

        $break = TimeEntry::query()->where('is_break', true)->first();
        $this->assertSame('2026-12-20 10:30:00', $break?->ended_at?->format('Y-m-d H:i:s'));
        $this->assertNull($service->openWorkDate());
        $this->assertNull($service->openEntry());
    }

    public function test_activity_start_keeps_the_selected_project(): void
    {
        $this->travelTo('2026-12-20 13:00:00');
        $project = Project::factory()->create();
        $activity = Activity::factory()->create(['name' => '会議']);

        $entry = app(WorkDayService::class)->startActivity($project, $activity);

        $this->assertSame($project->id, $entry->project_id);
        $this->assertSame($activity->id, $entry->activity_id);
        $this->assertSame('会議', $entry->activity_name);
    }
}
