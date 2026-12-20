<?php

namespace Tests\Feature;

use App\Livewire\DailyTracker;
use App\Models\Activity;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Tracking\WorkDayService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DailyTrackerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_daily_page_shows_the_selected_date_and_empty_state(): void
    {
        $this->travelTo('2026-12-20 09:00:00');

        $this->get('/')
            ->assertOk()
            ->assertSee('実績入力')
            ->assertSee('月次')
            ->assertSee('案件管理')
            ->assertSeeInOrder(['案件管理', '共通項目', 'タスク管理'])
            ->assertDontSee('>実績</a>', false)
            ->assertSee('2026/12/20 (日)')
            ->assertSee('この日の区間はありません。')
            ->assertSee('この日の案件別の実績はありません。');
    }

    public function test_date_navigation_changes_the_visible_day(): void
    {
        $this->travelTo('2026-12-20 09:00:00');

        Livewire::test(DailyTracker::class)
            ->call('previousDay')
            ->assertSee('2026/12/19 (土)')
            ->call('goToday')
            ->assertSee('2026/12/20 (日)');
    }

    public function test_today_button_is_disabled_on_the_current_day(): void
    {
        $this->travelTo('2026-12-20 09:00:00');

        $todayPage = Livewire::test(DailyTracker::class);
        $previousDay = Livewire::test(DailyTracker::class)->call('previousDay');

        $this->assertMatchesRegularExpression('/wire:click="goToday"\s+disabled[\s>]/', $todayPage->html());
        $this->assertDoesNotMatchRegularExpression('/wire:click="goToday"\s+disabled[\s>]/', $previousDay->html());
    }

    public function test_starting_a_task_shows_the_running_entry_and_project_actual(): void
    {
        $this->travelTo('2026-12-20 09:15:00');
        $project = Project::factory()->create(['name' => '案件A']);
        $task = Task::factory()->for($project)->create(['name' => '設計']);

        Livewire::test(DailyTracker::class)
            ->call('openStartPanel')
            ->set('selectedProjectId', $project->id)
            ->set('selectedTaskId', $task->id)
            ->call('startSelected')
            ->assertSee('計測中')
            ->assertSee('案件Aの設計')
            ->assertSee('09:15〜');

        $this->travelTo('2026-12-20 10:15:00');

        Livewire::test(DailyTracker::class)
            ->assertSee('案件A')
            ->assertSee('1:00');
    }

    public function test_break_and_end_work_close_the_day(): void
    {
        $this->travelTo('2026-12-20 09:00:00');
        $task = Task::factory()->create();
        app(WorkDayService::class)->startTask($task);

        $this->travelTo('2026-12-20 10:00:00');

        Livewire::test(DailyTracker::class)
            ->call('startBreak')
            ->assertSee('休憩')
            ->call('endWork')
            ->assertSee('計測中の区間はありません');

        $this->assertSame(0, TimeEntry::query()->whereNull('ended_at')->count());
    }

    public function test_added_task_starts_as_not_started_and_can_be_selected(): void
    {
        $this->travelTo('2026-12-20 09:00:00');
        $project = Project::factory()->create(['name' => '案件A']);

        Livewire::test(DailyTracker::class)
            ->call('openStartPanel')
            ->set('selectedProjectId', $project->id)
            ->set('newTaskName', '調査')
            ->call('addTaskAndSelect')
            ->assertSee('調査')
            ->assertSet('selectedTaskId', Task::query()->where('name', '調査')->value('id'));

        $this->assertDatabaseHas('tasks', [
            'project_id' => $project->id,
            'name' => '調査',
            'status' => '未着手',
        ]);
    }

    public function test_unused_projects_and_activities_are_omitted_from_start_choices(): void
    {
        $this->travelTo('2026-12-20 09:00:00');
        $project = Project::factory()->create(['name' => '使用中案件']);
        Project::factory()->unused()->create(['name' => '未使用案件']);
        Activity::factory()->create(['name' => '使用中項目']);
        Activity::factory()->unused()->create(['name' => '未使用項目']);

        Livewire::test(DailyTracker::class)
            ->call('openStartPanel')
            ->set('selectedProjectId', $project->id)
            ->assertSee('使用中案件')
            ->assertDontSee('未使用案件')
            ->assertSee('使用中項目')
            ->assertDontSee('未使用項目');
    }

    public function test_gap_between_intervals_is_shown_as_unfilled(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $task = Task::factory()->create(['name' => '設計']);
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 10:00:00',
            'project_id' => $task->project_id,
        ]);
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 10:30:00',
            'ended_at' => '2026-12-20 11:00:00',
            'project_id' => $task->project_id,
        ]);

        Livewire::test(DailyTracker::class)
            ->assertSee('未記入')
            ->assertSee('0:30');
    }

    public function test_interval_can_be_added_from_the_daily_page(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $project = Project::factory()->create(['name' => '案件A']);
        $task = Task::factory()->for($project)->create(['name' => '実装']);

        Livewire::test(DailyTracker::class)
            ->call('openAddPanel')
            ->set('startTime', '09:00')
            ->set('endTime', '10:00')
            ->set('contentKind', 'task')
            ->set('editProjectId', $project->id)
            ->set('editTaskId', $task->id)
            ->call('saveInterval')
            ->assertSee('案件Aの実装')
            ->assertSee('09:00')
            ->assertSee('10:00');

        $this->assertDatabaseHas('time_entries', [
            'task_id' => $task->id,
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 10:00:00',
        ]);
    }

    public function test_overlapping_interval_shows_an_error_on_the_daily_page(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $project = Project::factory()->create(['name' => '案件A']);
        $task = Task::factory()->for($project)->create(['name' => '実装']);
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 10:00:00',
            'project_id' => $project->id,
        ]);

        Livewire::test(DailyTracker::class)
            ->call('openAddPanel')
            ->set('startTime', '09:30')
            ->set('endTime', '10:30')
            ->set('contentKind', 'task')
            ->set('editProjectId', $project->id)
            ->set('editTaskId', $task->id)
            ->call('saveInterval')
            ->assertSee('その時刻には、すでに区間があります。');

        $this->assertSame(1, TimeEntry::query()->count());
    }

    public function test_overnight_interval_is_shown_with_the_next_day_prefix(): void
    {
        $this->travelTo('2026-12-21 09:00:00');
        $task = Task::factory()->create(['name' => '夜間作業']);
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 23:30:00',
            'ended_at' => '2026-12-21 00:45:00',
            'project_id' => $task->project_id,
        ]);

        Livewire::test(DailyTracker::class)
            ->call('previousDay')
            ->assertSee('23:30')
            ->assertSee('翌 00:45');
    }

    public function test_gap_can_be_filled_from_the_daily_page(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $project = Project::factory()->create(['name' => '案件A']);
        $task = Task::factory()->for($project)->create(['name' => '実装']);
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 10:00:00',
            'project_id' => $project->id,
        ]);
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 10:30:00',
            'ended_at' => '2026-12-20 11:30:00',
            'project_id' => $project->id,
        ]);

        Livewire::test(DailyTracker::class)
            ->call('openGapEditor', '2026-12-20 10:00:00', '2026-12-20 10:30:00')
            ->set('contentKind', 'task')
            ->set('editProjectId', $project->id)
            ->set('editTaskId', $task->id)
            ->call('saveInterval')
            ->assertSee('10:00')
            ->assertSee('10:30');

        $this->assertDatabaseHas('time_entries', [
            'task_id' => $task->id,
            'started_at' => '2026-12-20 10:00:00',
            'ended_at' => '2026-12-20 10:30:00',
        ]);
    }
}
