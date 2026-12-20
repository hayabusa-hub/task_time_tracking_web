<?php

namespace Tests\Feature;

use App\Livewire\ManageTasks;
use App\Livewire\TaskHistory;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TaskHistoryTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_task_list_shows_recorded_totals_and_worked_dates(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $project = Project::factory()->create(['name' => '案件A']);
        $task = Task::factory()->for($project)->create(['name' => '設計']);
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-11-30',
            'started_at' => '2026-11-30 09:00:00',
            'ended_at' => '2026-11-30 10:00:00',
            'project_id' => $project->id,
        ]);
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 11:00:00',
            'project_id' => $project->id,
            'memo' => 'レビュー',
        ]);

        Livewire::test(ManageTasks::class)
            ->assertSee('設計')
            ->assertSee('3:00')
            ->assertSee('2:00')
            ->assertSee('2026/11/30')
            ->assertSee('2026/12/20');

        Livewire::test(TaskHistory::class, ['task' => $task])
            ->assertSee('案件Aの設計')
            ->assertSee('レビュー')
            ->assertSee('合計');
    }
}
