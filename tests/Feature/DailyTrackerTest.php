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
            ->assertSee('2026/12/20')
            ->assertSee('この日の区間はありません。')
            ->assertSee('この日の案件別の実績はありません。');
    }

    public function test_date_navigation_changes_the_visible_day(): void
    {
        $this->travelTo('2026-12-20 09:00:00');

        Livewire::test(DailyTracker::class)
            ->call('previousDay')
            ->assertSee('2026/12/19')
            ->call('goToday')
            ->assertSee('2026/12/20');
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
}
