<?php

namespace Tests\Feature;

use App\Livewire\DailyTracker;
use App\Livewire\MonthDays;
use App\Livewire\MonthOverview;
use App\Livewire\MonthProject;
use App\Models\Project;
use App\Models\ProjectRound;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MonthReportTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_round_can_be_saved_from_the_daily_page(): void
    {
        $this->travelTo('2026-12-20 18:00:00');
        $project = Project::factory()->create(['name' => '案件A']);
        $task = Task::factory()->for($project)->create(['name' => '設計']);
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 18:00:00',
            'project_id' => $project->id,
        ]);

        Livewire::test(DailyTracker::class)
            ->set('roundTexts.'.$project->id, '10:00')
            ->call('saveRound', $project->id)
            ->assertSee('10:00')
            ->assertSee('2:00');

        $this->assertDatabaseHas('project_rounds', [
            'project_id' => $project->id,
            'rounded_minutes' => 600,
        ]);
    }

    public function test_invalid_round_shows_the_message_and_keeps_the_actual_time(): void
    {
        $this->travelTo('2026-12-20 18:00:00');
        $project = Project::factory()->create(['name' => '案件A']);
        $task = Task::factory()->for($project)->create();
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 10:00:00',
            'project_id' => $project->id,
        ]);

        Livewire::test(DailyTracker::class)
            ->set('roundTexts.'.$project->id, '十時')
            ->call('saveRound', $project->id)
            ->assertSee('丸めは 5:00 のように入力してください。');

        $this->assertSame(0, ProjectRound::query()->count());
    }

    public function test_month_page_shows_project_totals_and_daily_overtime(): void
    {
        $this->travelTo('2026-12-20 18:00:00');
        $project = Project::factory()->create(['name' => '案件A']);
        $task = Task::factory()->for($project)->create(['name' => '設計']);
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 18:00:00',
            'project_id' => $project->id,
            'memo' => '仕様確認',
        ]);

        $this->get('/month')
            ->assertOk()
            ->assertSee('2026年12月')
            ->assertSee('案件A')
            ->assertSee('9:00')
            ->assertSee('1:00');

        Livewire::test(MonthDays::class)
            ->assertSee('2026/12/20')
            ->assertSee('9:00');

        Livewire::test(MonthProject::class, ['project' => $project])
            ->assertSee('設計')
            ->assertSee('仕様確認')
            ->assertSee('合計');
    }

    public function test_task_detail_shows_recorded_time_and_remaining_plan(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $project = Project::factory()->create(['name' => '案件A']);
        $task = Task::factory()->for($project)->create([
            'name' => '設計',
            'planned_minutes' => 60,
        ]);
        $entry = TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 11:00:00',
            'project_id' => $project->id,
        ]);

        Livewire::test(DailyTracker::class)
            ->call('showTaskDetail', $entry->id)
            ->assertSee('案件Aの設計')
            ->assertSee('予定')
            ->assertSee('1:00')
            ->assertSee('累計')
            ->assertSee('2:00')
            ->assertSee('-1:00');
    }

    public function test_this_month_button_is_disabled_on_the_current_month(): void
    {
        $this->travelTo('2026-12-20 09:00:00');

        $thisMonth = Livewire::test(MonthOverview::class);
        $previousMonth = Livewire::test(MonthOverview::class)->call('previousMonth');

        $this->assertMatchesRegularExpression('/wire:click="thisMonth"\s+disabled[\s>]/', $thisMonth->html());
        $this->assertDoesNotMatchRegularExpression('/wire:click="thisMonth"\s+disabled[\s>]/', $previousMonth->html());
    }
}
