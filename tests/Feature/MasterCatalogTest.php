<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Activity;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Tracking\MasterCatalog;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class MasterCatalogTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_project_with_a_task_cannot_be_deleted(): void
    {
        $project = Project::factory()->create();
        Task::factory()->for($project)->create();

        $error = app(MasterCatalog::class)->deleteProject($project);

        $this->assertSame('この案件を使っているタスクか実績があるため、削除できません。', $error);
        $this->assertModelExists($project);
    }

    public function test_unused_project_without_tasks_or_entries_can_be_deleted(): void
    {
        $project = Project::factory()->unused()->create();

        $error = app(MasterCatalog::class)->deleteProject($project);

        $this->assertNull($error);
        $this->assertModelMissing($project);
    }

    public function test_moving_a_project_up_skips_hidden_unused_neighbors(): void
    {
        $first = Project::factory()->create(['name' => '先頭', 'display_order' => 1]);
        Project::factory()->unused()->create(['name' => '未使用', 'display_order' => 2]);
        $third = Project::factory()->create(['name' => '末尾', 'display_order' => 3]);

        app(MasterCatalog::class)->moveProject($third, -1, false);

        $this->assertSame(
            ['末尾', '未使用', '先頭'],
            Project::query()->orderBy('display_order')->orderBy('id')->pluck('name')->all(),
        );
        $this->assertTrue($first->fresh()->display_order > $third->fresh()->display_order);
    }

    public function test_task_with_an_entry_cannot_be_deleted(): void
    {
        $task = Task::factory()->create();
        TimeEntry::factory()->for($task)->create([
            'project_id' => $task->project_id,
        ]);

        $error = app(MasterCatalog::class)->deleteTask($task);

        $this->assertSame('このタスクの実績があるため、削除できません。状態を未着手、完了、または保留にしてください。', $error);
        $this->assertModelExists($task);
    }

    public function test_moving_a_task_stays_inside_the_same_project(): void
    {
        $project = Project::factory()->create(['display_order' => 1]);
        $other = Project::factory()->create(['display_order' => 2]);
        $first = Task::factory()->for($project)->create(['name' => '先', 'display_order' => 1]);
        $second = Task::factory()->for($project)->create(['name' => '後', 'display_order' => 2]);
        Task::factory()->for($other)->create(['name' => '別案件', 'display_order' => 1]);

        app(MasterCatalog::class)->moveTask($second, -1, false);

        $this->assertSame(
            ['後', '先'],
            Task::query()->where('project_id', $project->id)->orderBy('display_order')->pluck('name')->all(),
        );
        $this->assertSame($project->id, $first->fresh()->project_id);
        $this->assertSame($project->id, $second->fresh()->project_id);
    }

    public function test_completed_task_is_skipped_when_moving_if_completed_are_hidden(): void
    {
        $project = Project::factory()->create();
        Task::factory()->for($project)->create(['name' => '進行', 'display_order' => 1]);
        Task::factory()->for($project)->completed()->create(['name' => '完了済み', 'display_order' => 2]);
        $last = Task::factory()->for($project)->create(['name' => '後ろ', 'display_order' => 3]);

        app(MasterCatalog::class)->moveTask($last, -1, false);

        $this->assertSame(
            ['後ろ', '完了済み', '進行'],
            Task::query()->where('project_id', $project->id)->orderBy('display_order')->pluck('name')->all(),
        );
    }

    public function test_changing_a_task_project_places_it_at_the_end_of_the_new_project(): void
    {
        $from = Project::factory()->create();
        $to = Project::factory()->create();
        Task::factory()->for($to)->create(['display_order' => 4]);
        $task = Task::factory()->for($from)->create(['name' => '移動', 'display_order' => 1]);

        app(MasterCatalog::class)->updateTask($task, $to, '移動', 90, TaskStatus::OnHold);

        $task->refresh();
        $this->assertSame($to->id, $task->project_id);
        $this->assertSame(5, $task->display_order);
        $this->assertSame(90, $task->planned_minutes);
        $this->assertSame(TaskStatus::OnHold, $task->status);
    }

    public function test_renaming_an_activity_updates_past_entry_names(): void
    {
        $activity = Activity::factory()->create(['name' => '会議']);
        $entry = TimeEntry::factory()->create([
            'task_id' => null,
            'project_id' => Project::factory(),
            'activity_id' => $activity->id,
            'activity_name' => '会議',
        ]);

        app(MasterCatalog::class)->updateActivity($activity, '打合せ', false);

        $this->assertSame('打合せ', $activity->fresh()->name);
        $this->assertSame('打合せ', $entry->fresh()->activity_name);
    }

    public function test_activity_with_an_entry_cannot_be_deleted(): void
    {
        $activity = Activity::factory()->create(['name' => '会議']);
        TimeEntry::factory()->create([
            'task_id' => null,
            'project_id' => Project::factory(),
            'activity_id' => $activity->id,
            'activity_name' => '会議',
        ]);

        $error = app(MasterCatalog::class)->deleteActivity($activity);

        $this->assertSame('この共通項目の実績があるため、削除できません。使用しないにしてください。', $error);
        $this->assertModelExists($activity);
    }
}
