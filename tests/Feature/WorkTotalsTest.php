<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Project;
use App\Models\ProjectRound;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Tracking\ProjectRoundBook;
use App\Tracking\WorkTotals;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class WorkTotalsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_overtime_starts_after_eight_project_hours(): void
    {
        $this->travelTo('2026-12-20 18:00:00');
        $project = Project::factory()->create(['name' => '案件A']);
        $task = Task::factory()->for($project)->create();
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 18:00:00',
            'project_id' => $project->id,
        ]);

        $day = app(WorkTotals::class)->forDay(CarbonImmutable::parse('2026-12-20'), $this->entriesOn('2026-12-20'));

        $this->assertSame('9:00', $day['projects'][0]['actual']);
        $this->assertSame('9:00', $day['projects'][0]['rounded']);
        $this->assertSame('1:00', $day['actual_overtime']);
        $this->assertSame('1:00', $day['round_overtime']);
    }

    public function test_work_without_a_project_is_left_out_of_overtime(): void
    {
        $this->travelTo('2026-12-20 18:00:00');
        $project = Project::factory()->create();
        $task = Task::factory()->for($project)->create();
        $activity = Activity::factory()->create(['name' => '移動']);
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 17:00:00',
            'project_id' => $project->id,
        ]);
        TimeEntry::factory()->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 17:00:00',
            'ended_at' => '2026-12-20 18:00:00',
            'task_id' => null,
            'project_id' => null,
            'activity_id' => $activity->id,
            'activity_name' => $activity->name,
        ]);

        $day = app(WorkTotals::class)->forDay(CarbonImmutable::parse('2026-12-20'), $this->entriesOn('2026-12-20'));

        $this->assertSame('8:00', $day['actual_work_total']);
        $this->assertSame('0:00', $day['actual_overtime']);
    }

    public function test_saved_round_replaces_the_actual_time(): void
    {
        $this->travelTo('2026-12-20 18:00:00');
        $project = Project::factory()->create();
        $task = Task::factory()->for($project)->create();
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 18:00:00',
            'project_id' => $project->id,
        ]);
        ProjectRound::query()->create([
            'work_date' => '2026-12-20',
            'project_id' => $project->id,
            'rounded_minutes' => 600,
        ]);

        $day = app(WorkTotals::class)->forDay(CarbonImmutable::parse('2026-12-20'), $this->entriesOn('2026-12-20'));

        $this->assertSame('9:00', $day['projects'][0]['actual']);
        $this->assertSame('10:00', $day['projects'][0]['rounded']);
        $this->assertSame('2:00', $day['round_overtime']);
    }

    public function test_monthly_overtime_adds_each_day_over_eight_hours(): void
    {
        $this->travelTo('2026-12-20 18:00:00');
        $project = Project::factory()->create(['name' => '案件A']);
        $task = Task::factory()->for($project)->create();
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-19',
            'started_at' => '2026-12-19 09:00:00',
            'ended_at' => '2026-12-19 14:00:00',
            'project_id' => $project->id,
        ]);
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 18:00:00',
            'project_id' => $project->id,
        ]);

        $month = app(WorkTotals::class)->forMonth(CarbonImmutable::parse('2026-12-01'));

        $this->assertSame('14:00', $month['actual_total']);
        $this->assertSame('1:00', $month['actual_overtime']);
        $this->assertSame('案件A', $month['lines'][0]['name']);
    }

    public function test_clearing_a_round_removes_the_saved_value(): void
    {
        $project = Project::factory()->create();
        ProjectRound::query()->create([
            'work_date' => '2026-12-20',
            'project_id' => $project->id,
            'rounded_minutes' => 300,
        ]);

        $error = app(ProjectRoundBook::class)->save(
            CarbonImmutable::parse('2026-12-20'),
            $project,
            '',
            240,
        );

        $this->assertNull($error);
        $this->assertSame(0, ProjectRound::query()->count());
    }

    public function test_invalid_round_text_is_rejected(): void
    {
        $project = Project::factory()->create();

        $error = app(ProjectRoundBook::class)->save(
            CarbonImmutable::parse('2026-12-20'),
            $project,
            '五時間',
            240,
        );

        $this->assertSame('丸めは 5:00 のように入力してください。', $error);
        $this->assertSame(0, ProjectRound::query()->count());
    }

    /**
     * @return Collection<int, TimeEntry>
     */
    private function entriesOn(string $date)
    {
        return TimeEntry::query()
            ->with(['task.project', 'project', 'activity'])
            ->whereDate('work_date', $date)
            ->get();
    }
}
