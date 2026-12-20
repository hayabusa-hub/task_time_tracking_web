<?php

namespace App\Tracking;

use App\Enums\TaskStatus;
use App\Models\Activity;
use App\Models\AppState;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WorkDayService
{
    public const OPEN_WORK_DATE_KEY = 'open_work_date';

    public function __construct(private WorkClock $clock) {}

    public function openEntry(): ?TimeEntry
    {
        return TimeEntry::query()
            ->with(['task.project', 'project', 'activity'])
            ->whereNull('ended_at')
            ->orderBy('started_at')
            ->orderBy('id')
            ->first();
    }

    public function openWorkDate(): ?CarbonImmutable
    {
        $value = AppState::query()->where('key', self::OPEN_WORK_DATE_KEY)->value('value');

        if (! is_string($value) || $value === '') {
            return null;
        }

        return CarbonImmutable::parse($value)->startOfDay();
    }

    public function startTask(Task $task, string $memo = ''): TimeEntry
    {
        return DB::transaction(function () use ($task, $memo): TimeEntry {
            $this->lockOpenEntries();

            $open = $this->openEntry();
            $alreadyRunning = $open !== null && ! $open->is_break && $open->task_id === $task->id;
            $promoted = $this->promoteIfNotStarted($task);

            if ($promoted) {
                $task->save();
            }

            if ($alreadyRunning) {
                return $open;
            }

            $this->closeOpen();

            $task->loadMissing('project');

            return $this->beginEntry([
                'task_id' => $task->id,
                'project_id' => $task->project_id,
                'activity_id' => null,
                'activity_name' => '',
                'is_break' => false,
                'memo' => trim($memo),
            ]);
        });
    }

    public function startActivity(Project $project, Activity $activity, string $memo = ''): TimeEntry
    {
        return DB::transaction(function () use ($project, $activity, $memo): TimeEntry {
            $this->lockOpenEntries();

            $open = $this->openEntry();
            if ($open !== null && ! $open->is_break && $open->activity_id === $activity->id && $open->project_id === $project->id) {
                return $open;
            }

            $this->closeOpen();

            return $this->beginEntry([
                'task_id' => null,
                'project_id' => $project->id,
                'activity_id' => $activity->id,
                'activity_name' => $activity->name,
                'is_break' => false,
                'memo' => trim($memo),
            ]);
        });
    }

    public function startBreak(): TimeEntry
    {
        return DB::transaction(function (): TimeEntry {
            $this->lockOpenEntries();

            $open = $this->openEntry();
            if ($open !== null && $open->is_break) {
                return $open;
            }

            $this->closeOpen();

            return $this->beginEntry([
                'task_id' => null,
                'project_id' => null,
                'activity_id' => null,
                'activity_name' => '',
                'is_break' => true,
                'memo' => '',
            ]);
        });
    }

    public function endWorkDay(): void
    {
        DB::transaction(function (): void {
            $this->lockOpenEntries();

            if ($this->openWorkDate() === null) {
                return;
            }

            $this->closeOpen();
            $this->storeOpenWorkDate(null);
        });
    }

    /**
     * @param  array{task_id: ?string, project_id: ?string, activity_id: ?string, activity_name: string, is_break: bool, memo: string}  $attributes
     */
    private function beginEntry(array $attributes): TimeEntry
    {
        $today = $this->clock->today();
        $day = $this->openWorkDate() ?? $today;

        if ($today->gt($day->addDay()) || $today->lt($day)) {
            $day = $today;
        }

        $entry = TimeEntry::query()->create([
            ...$attributes,
            'work_date' => $day->toDateString(),
            'started_at' => $this->clock->nowMinute(),
            'ended_at' => null,
        ]);

        $this->storeOpenWorkDate($day);

        return $entry->fresh(['task.project', 'project', 'activity']) ?? $entry;
    }

    private function closeOpen(): void
    {
        $open = $this->openEntry();

        if ($open === null) {
            return;
        }

        $open->ended_at = $this->closedAt($open);
        $open->save();
    }

    private function closedAt(TimeEntry $open): CarbonImmutable
    {
        $now = $this->clock->nowMinute();
        $today = $this->clock->today();
        $workDate = CarbonImmutable::parse($open->work_date)->startOfDay();
        $startedAt = CarbonImmutable::parse($open->started_at);
        $startedNextDay = $startedAt->toDateString() > $workDate->toDateString();
        $nextDay = $workDate->addDay();

        if ($startedNextDay) {
            if ($today->equalTo($nextDay) && $now->gt($startedAt)) {
                return $now;
            }

            if ($today->equalTo($nextDay)) {
                return $startedAt->addMinute();
            }

            return $nextDay->setTime(23, 59);
        }

        if ($today->equalTo($workDate)) {
            return $now->gt($startedAt) ? $now : $startedAt->addMinute();
        }

        if ($today->equalTo($nextDay)) {
            return $now;
        }

        return $nextDay->setTime(23, 59);
    }

    private function promoteIfNotStarted(Task $task): bool
    {
        if ($task->status !== TaskStatus::NotStarted) {
            return false;
        }

        $task->status = TaskStatus::InProgress;

        return true;
    }

    private function storeOpenWorkDate(?CarbonImmutable $day): void
    {
        AppState::query()->updateOrCreate(
            ['key' => self::OPEN_WORK_DATE_KEY],
            ['value' => $day?->toDateString()],
        );
    }

    private function lockOpenEntries(): void
    {
        TimeEntry::query()->whereNull('ended_at')->lockForUpdate()->get();

        if (TimeEntry::query()->whereNull('ended_at')->count() > 1) {
            throw new RuntimeException('計測中の区間が複数あります。');
        }
    }
}
