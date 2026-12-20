<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Tracking\IntervalEditor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class IntervalEditorTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_interval_can_be_added_when_the_time_is_free(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $task = Task::factory()->create();

        $error = app(IntervalEditor::class)->add(
            CarbonImmutable::parse('2026-12-20'),
            CarbonImmutable::parse('2026-12-20 09:00:00'),
            CarbonImmutable::parse('2026-12-20 10:00:00'),
            $this->taskWork($task),
        );

        $this->assertNull($error);
        $this->assertDatabaseHas('time_entries', [
            'task_id' => $task->id,
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 10:00:00',
        ]);
    }

    public function test_overlapping_interval_is_rejected(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $task = Task::factory()->create();
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 10:00:00',
            'project_id' => $task->project_id,
        ]);

        $error = app(IntervalEditor::class)->add(
            CarbonImmutable::parse('2026-12-20'),
            CarbonImmutable::parse('2026-12-20 09:30:00'),
            CarbonImmutable::parse('2026-12-20 10:30:00'),
            $this->taskWork($task),
        );

        $this->assertSame('その時刻には、すでに区間があります。', $error);
        $this->assertSame(1, TimeEntry::query()->count());
    }

    public function test_interval_cannot_be_added_after_the_running_entry(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $task = Task::factory()->create();
        TimeEntry::factory()->for($task)->open()->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 11:00:00',
            'project_id' => $task->project_id,
        ]);

        $error = app(IntervalEditor::class)->add(
            CarbonImmutable::parse('2026-12-20'),
            CarbonImmutable::parse('2026-12-20 11:15:00'),
            CarbonImmutable::parse('2026-12-20 11:45:00'),
            $this->taskWork($task),
        );

        $this->assertSame('計測中の区間より後には追加できません。先に終了してください。', $error);
    }

    public function test_only_the_first_interval_can_change_its_start(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $task = Task::factory()->create();
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 10:00:00',
            'project_id' => $task->project_id,
        ]);
        $second = TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 10:00:00',
            'ended_at' => '2026-12-20 11:00:00',
            'project_id' => $task->project_id,
        ]);

        $error = app(IntervalEditor::class)->update(
            $second,
            CarbonImmutable::parse('2026-12-20 10:15:00'),
            CarbonImmutable::parse('2026-12-20 11:00:00'),
            false,
            $this->taskWork($task),
        );

        $this->assertSame('開始時刻は、最初の区間だけ変更できます。', $error);
        $this->assertSame('2026-12-20 10:00:00', $second->fresh()->started_at->format('Y-m-d H:i:s'));
    }

    public function test_changing_an_end_time_moves_the_following_start(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $task = Task::factory()->create();
        $first = TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 10:00:00',
            'project_id' => $task->project_id,
        ]);
        $second = TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 10:00:00',
            'ended_at' => '2026-12-20 11:00:00',
            'project_id' => $task->project_id,
        ]);

        $error = app(IntervalEditor::class)->update(
            $first,
            null,
            CarbonImmutable::parse('2026-12-20 10:30:00'),
            false,
            $this->taskWork($task),
        );

        $this->assertNull($error);
        $this->assertSame('2026-12-20 10:30:00', $first->fresh()->ended_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-20 10:30:00', $second->fresh()->started_at->format('Y-m-d H:i:s'));
    }

    public function test_gap_can_be_filled_with_a_task(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $project = Project::factory()->create();
        $firstTask = Task::factory()->for($project)->create();
        $secondTask = Task::factory()->for($project)->create();
        TimeEntry::factory()->for($firstTask)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 10:00:00',
            'project_id' => $project->id,
        ]);
        TimeEntry::factory()->for($secondTask)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 10:30:00',
            'ended_at' => '2026-12-20 11:30:00',
            'project_id' => $project->id,
        ]);

        $error = app(IntervalEditor::class)->editGap(
            CarbonImmutable::parse('2026-12-20'),
            CarbonImmutable::parse('2026-12-20 10:00:00'),
            CarbonImmutable::parse('2026-12-20 10:30:00'),
            CarbonImmutable::parse('2026-12-20 10:30:00'),
            false,
            $this->taskWork($firstTask),
        );

        $this->assertNull($error);
        $this->assertDatabaseHas('time_entries', [
            'task_id' => $firstTask->id,
            'started_at' => '2026-12-20 10:00:00',
            'ended_at' => '2026-12-20 10:30:00',
        ]);
    }

    public function test_overnight_interval_can_be_added(): void
    {
        $this->travelTo('2026-12-21 09:00:00');
        $task = Task::factory()->create();

        $error = app(IntervalEditor::class)->add(
            CarbonImmutable::parse('2026-12-20'),
            CarbonImmutable::parse('2026-12-20 23:30:00'),
            CarbonImmutable::parse('2026-12-21 00:45:00'),
            $this->taskWork($task),
        );

        $this->assertNull($error);
        $this->assertDatabaseHas('time_entries', [
            'started_at' => '2026-12-20 23:30:00',
            'ended_at' => '2026-12-21 00:45:00',
        ]);
    }

    public function test_deleting_an_interval_leaves_the_surrounding_records(): void
    {
        $task = Task::factory()->create();
        $entry = TimeEntry::factory()->for($task)->create([
            'project_id' => $task->project_id,
        ]);

        app(IntervalEditor::class)->delete($entry);

        $this->assertModelMissing($entry);
    }

    public function test_first_interval_start_can_be_changed(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $task = Task::factory()->create();
        $entry = TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 10:00:00',
            'project_id' => $task->project_id,
        ]);

        $error = app(IntervalEditor::class)->update(
            $entry,
            CarbonImmutable::parse('2026-12-20 08:30:00'),
            CarbonImmutable::parse('2026-12-20 10:00:00'),
            false,
            $this->taskWork($task),
        );

        $this->assertNull($error);
        $this->assertSame('2026-12-20 08:30:00', $entry->fresh()->started_at->format('Y-m-d H:i:s'));
    }

    public function test_stored_interval_can_be_turned_into_an_unfilled_gap(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $task = Task::factory()->create();
        $entry = TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 10:00:00',
            'project_id' => $task->project_id,
        ]);

        $error = app(IntervalEditor::class)->update(
            $entry,
            null,
            CarbonImmutable::parse('2026-12-20 10:00:00'),
            true,
            $this->taskWork($task),
        );

        $this->assertNull($error);
        $this->assertModelMissing($entry);
    }

    public function test_gap_memo_requires_selected_content(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $task = Task::factory()->create();
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 10:00:00',
            'project_id' => $task->project_id,
        ]);
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 10:30:00',
            'ended_at' => '2026-12-20 11:30:00',
            'project_id' => $task->project_id,
        ]);

        $error = app(IntervalEditor::class)->editGap(
            CarbonImmutable::parse('2026-12-20'),
            CarbonImmutable::parse('2026-12-20 10:00:00'),
            CarbonImmutable::parse('2026-12-20 10:30:00'),
            CarbonImmutable::parse('2026-12-20 10:30:00'),
            true,
            [
                'is_break' => false,
                'task_id' => null,
                'project_id' => null,
                'activity_id' => null,
                'memo' => 'あとで書く',
            ],
        );

        $this->assertSame('メモを残すには、内容を選んでください。', $error);
        $this->assertSame(2, TimeEntry::query()->count());
    }

    public function test_shortening_a_gap_moves_the_following_start(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $task = Task::factory()->create();
        TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 10:00:00',
            'project_id' => $task->project_id,
        ]);
        $second = TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 10:30:00',
            'ended_at' => '2026-12-20 11:30:00',
            'project_id' => $task->project_id,
        ]);

        $error = app(IntervalEditor::class)->editGap(
            CarbonImmutable::parse('2026-12-20'),
            CarbonImmutable::parse('2026-12-20 10:00:00'),
            CarbonImmutable::parse('2026-12-20 10:30:00'),
            CarbonImmutable::parse('2026-12-20 10:15:00'),
            true,
            [
                'is_break' => false,
                'task_id' => null,
                'project_id' => null,
                'activity_id' => null,
                'memo' => '',
            ],
        );

        $this->assertNull($error);
        $this->assertSame('2026-12-20 10:15:00', $second->fresh()->started_at->format('Y-m-d H:i:s'));
        $this->assertSame(2, TimeEntry::query()->count());
    }

    public function test_end_time_cannot_pass_the_following_interval_end(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $task = Task::factory()->create();
        $first = TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:00:00',
            'ended_at' => '2026-12-20 10:00:00',
            'project_id' => $task->project_id,
        ]);
        $second = TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 10:00:00',
            'ended_at' => '2026-12-20 11:00:00',
            'project_id' => $task->project_id,
        ]);

        $error = app(IntervalEditor::class)->update(
            $first,
            null,
            CarbonImmutable::parse('2026-12-20 11:00:00'),
            false,
            $this->taskWork($task),
        );

        $this->assertSame('次の区間の終了より前にしてください。', $error);
        $this->assertSame('2026-12-20 10:00:00', $first->fresh()->ended_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-20 10:00:00', $second->fresh()->started_at->format('Y-m-d H:i:s'));
    }

    public function test_adding_a_not_started_task_marks_it_in_progress(): void
    {
        $this->travelTo('2026-12-20 12:00:00');
        $task = Task::factory()->notStarted()->create();

        $error = app(IntervalEditor::class)->add(
            CarbonImmutable::parse('2026-12-20'),
            CarbonImmutable::parse('2026-12-20 09:00:00'),
            CarbonImmutable::parse('2026-12-20 10:00:00'),
            $this->taskWork($task),
        );

        $this->assertNull($error);
        $this->assertSame(TaskStatus::InProgress, $task->fresh()->status);
    }

    public function test_overnight_edit_moves_the_following_next_day_start(): void
    {
        $this->travelTo('2026-12-21 09:00:00');
        $task = Task::factory()->create();
        $first = TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 23:00:00',
            'ended_at' => '2026-12-20 23:30:00',
            'project_id' => $task->project_id,
        ]);
        $second = TimeEntry::factory()->for($task)->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 23:30:00',
            'ended_at' => '2026-12-21 00:30:00',
            'project_id' => $task->project_id,
        ]);

        $error = app(IntervalEditor::class)->update(
            $first,
            null,
            CarbonImmutable::parse('2026-12-21 00:15:00'),
            false,
            $this->taskWork($task),
        );

        $this->assertNull($error);
        $this->assertSame('2026-12-21 00:15:00', $first->fresh()->ended_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-21 00:15:00', $second->fresh()->started_at->format('Y-m-d H:i:s'));
    }

    /**
     * @return array{is_break: bool, task_id: ?string, project_id: ?string, activity_id: ?string, memo: string}
     */
    private function taskWork(Task $task): array
    {
        return [
            'is_break' => false,
            'task_id' => $task->id,
            'project_id' => $task->project_id,
            'activity_id' => null,
            'memo' => '',
        ];
    }
}
