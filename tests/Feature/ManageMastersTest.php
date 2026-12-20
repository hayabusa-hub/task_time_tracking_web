<?php

namespace Tests\Feature;

use App\Livewire\ManageActivities;
use App\Livewire\ManageProjects;
use App\Livewire\ManageTasks;
use App\Models\Activity;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ManageMastersTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_project_can_be_created_from_the_management_page(): void
    {
        Livewire::test(ManageProjects::class)
            ->set('name', '新規案件')
            ->call('save')
            ->assertSee('新規案件');

        $this->assertDatabaseHas('projects', [
            'name' => '新規案件',
            'unused' => false,
        ]);
    }

    public function test_project_name_must_be_unique(): void
    {
        Project::factory()->create(['name' => '既存案件']);

        Livewire::test(ManageProjects::class)
            ->set('name', '既存案件')
            ->call('save')
            ->assertHasErrors(['name'])
            ->assertSee('同じ案件名がすでにあります。');
    }

    public function test_project_can_be_renamed(): void
    {
        $project = Project::factory()->create(['name' => '旧案件']);

        Livewire::test(ManageProjects::class)
            ->call('startEdit', $project->id)
            ->set('editName', '新案件')
            ->call('update')
            ->assertSee('新案件')
            ->assertDontSee('旧案件');

        $this->assertSame('新案件', $project->fresh()->name);
    }

    public function test_unused_project_is_hidden_until_unused_projects_are_shown(): void
    {
        Project::factory()->create(['name' => '使用中']);
        Project::factory()->unused()->create(['name' => '保管案件']);

        Livewire::test(ManageProjects::class)
            ->assertSee('使用中')
            ->assertDontSee('保管案件')
            ->set('showUnused', true)
            ->assertSee('保管案件');
    }

    public function test_project_with_a_task_shows_the_delete_blocked_message(): void
    {
        $project = Project::factory()->create(['name' => '使用中案件']);
        Task::factory()->for($project)->create();

        Livewire::test(ManageProjects::class)
            ->call('delete', $project->id)
            ->assertSee('この案件を使っているタスクか実績があるため、削除できません。');

        $this->assertModelExists($project);
    }

    public function test_create_form_is_hidden_until_new_task_is_opened(): void
    {
        Livewire::test(ManageTasks::class)
            ->assertSee('新しいタスク')
            ->assertDontSee('追加')
            ->call('openCreateForm')
            ->assertSee('追加')
            ->assertSet('status', '未着手')
            ->assertSeeHtmlInOrder([
                '<option value="未着手">未着手</option>',
                '<option value="進行中">進行中</option>',
                '<option value="完了">完了</option>',
                '<option value="保留">保留</option>',
            ]);
    }

    public function test_task_created_without_a_status_is_not_started(): void
    {
        $project = Project::factory()->create();

        $task = Task::query()->create([
            'project_id' => $project->id,
            'name' => '調査',
            'display_order' => 1,
        ]);

        $this->assertSame('未着手', $task->fresh()->status->value);
    }

    public function test_task_can_be_created_for_a_project(): void
    {
        $project = Project::factory()->create(['name' => '案件A']);

        Livewire::test(ManageTasks::class)
            ->call('openCreateForm')
            ->set('projectId', $project->id)
            ->set('name', '実装')
            ->set('planned', '5:00')
            ->call('save')
            ->assertSee('実装')
            ->assertSee('5:00')
            ->assertDontSee('追加');

        $this->assertDatabaseHas('tasks', [
            'project_id' => $project->id,
            'name' => '実装',
            'planned_minutes' => 300,
            'status' => '未着手',
        ]);
    }

    public function test_invalid_planned_time_is_rejected(): void
    {
        $project = Project::factory()->create();

        Livewire::test(ManageTasks::class)
            ->call('openCreateForm')
            ->set('projectId', $project->id)
            ->set('name', '実装')
            ->set('planned', '5時間')
            ->call('save')
            ->assertHasErrors(['planned'])
            ->assertSee('予定は 5:00 のように入力してください。')
            ->assertSee('追加');

        $this->assertDatabaseMissing('tasks', ['name' => '実装']);
    }

    public function test_task_status_and_project_can_be_changed(): void
    {
        $from = Project::factory()->create(['name' => '元案件']);
        $to = Project::factory()->create(['name' => '先案件']);
        $task = Task::factory()->for($from)->create(['name' => '設計']);

        Livewire::test(ManageTasks::class)
            ->call('startEdit', $task->id)
            ->set('editProjectId', $to->id)
            ->set('editName', '詳細設計')
            ->set('editPlanned', '1:30')
            ->set('editStatus', '保留')
            ->call('update')
            ->assertSee('詳細設計')
            ->assertSee('先案件')
            ->assertSee('1:30')
            ->assertSee('保留');

        $task->refresh();
        $this->assertSame($to->id, $task->project_id);
        $this->assertSame('詳細設計', $task->name);
        $this->assertSame(90, $task->planned_minutes);
        $this->assertSame('保留', $task->status->value);
    }

    public function test_completed_task_is_hidden_until_completed_tasks_are_shown(): void
    {
        $project = Project::factory()->create();
        Task::factory()->for($project)->create(['name' => '進行中タスク']);
        Task::factory()->for($project)->completed()->create(['name' => '完了タスク']);

        Livewire::test(ManageTasks::class)
            ->assertSee('進行中タスク')
            ->assertDontSee('完了タスク')
            ->set('showCompleted', true)
            ->assertSee('完了タスク');
    }

    public function test_task_with_an_entry_shows_the_delete_blocked_message(): void
    {
        $task = Task::factory()->create(['name' => '実績あり']);
        TimeEntry::factory()->for($task)->create([
            'project_id' => $task->project_id,
        ]);

        Livewire::test(ManageTasks::class)
            ->call('delete', $task->id)
            ->assertSee('このタスクの実績があるため、削除できません。状態を未着手、完了、または保留にしてください。');

        $this->assertModelExists($task);
    }

    public function test_activity_name_must_be_unique(): void
    {
        Livewire::test(ManageActivities::class)
            ->set('name', '会議')
            ->call('save')
            ->assertSee('会議');

        Livewire::test(ManageActivities::class)
            ->set('name', '会議')
            ->call('save')
            ->assertHasErrors(['name'])
            ->assertSee('同じ項目名がすでにあります。');
    }

    public function test_renaming_an_activity_updates_the_list_and_past_entries(): void
    {
        $activity = Activity::factory()->create(['name' => '会議']);
        $entry = TimeEntry::factory()->create([
            'task_id' => null,
            'project_id' => Project::factory(),
            'activity_id' => $activity->id,
            'activity_name' => '会議',
        ]);

        Livewire::test(ManageActivities::class)
            ->call('startEdit', $activity->id)
            ->set('editName', '打合せ')
            ->call('update')
            ->assertSee('打合せ')
            ->assertDontSee('会議');

        $this->assertSame('打合せ', $entry->fresh()->activity_name);
    }

    public function test_activity_with_an_entry_shows_the_delete_blocked_message(): void
    {
        $activity = Activity::factory()->create(['name' => '会議']);
        TimeEntry::factory()->create([
            'task_id' => null,
            'project_id' => Project::factory(),
            'activity_id' => $activity->id,
            'activity_name' => '会議',
        ]);

        Livewire::test(ManageActivities::class)
            ->call('delete', $activity->id)
            ->assertSee('この共通項目の実績があるため、削除できません。使用しないにしてください。');

        $this->assertModelExists($activity);
    }
}
