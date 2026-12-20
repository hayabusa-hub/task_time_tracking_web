<?php

namespace App\Livewire;

use App\Enums\TaskStatus;
use App\Models\Activity;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Tracking\DailyBoard;
use App\Tracking\IntervalEditor;
use App\Tracking\ProjectRoundBook;
use App\Tracking\TimeFormatter;
use App\Tracking\WorkClock;
use App\Tracking\WorkDayService;
use App\Tracking\WorkTotals;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('実績入力')]
class DailyTracker extends Component
{
    public string $selectedDate = '';

    public bool $showStartPanel = false;

    public string $selectedProjectId = '';

    public string $selectedTaskId = '';

    public string $memo = '';

    public string $newTaskName = '';

    public bool $showIntervalPanel = false;

    public string $intervalMode = '';

    public string $editingEntryId = '';

    public string $gapStart = '';

    public string $gapEnd = '';

    public string $startTime = '';

    public bool $startNextDay = false;

    public bool $canEditStart = false;

    public string $endTime = '';

    public bool $endNextDay = false;

    public bool $keepRunning = false;

    public bool $canKeepRunning = false;

    public string $contentKind = 'task';

    public string $editProjectId = '';

    public string $editTaskId = '';

    public string $editActivityId = '';

    public string $editMemo = '';

    public string $intervalError = '';

    /**
     * @var array<string, string>
     */
    public array $roundTexts = [];

    public string $roundDate = '';

    public string $roundError = '';

    public string $detailEntryId = '';

    private DailyBoard $dailyBoard;

    private WorkDayService $workDay;

    private IntervalEditor $intervalEditor;

    private TimeFormatter $formatter;

    private ProjectRoundBook $rounds;

    private WorkTotals $totals;

    public function boot(
        DailyBoard $dailyBoard,
        WorkDayService $workDay,
        IntervalEditor $intervalEditor,
        TimeFormatter $formatter,
        ProjectRoundBook $rounds,
        WorkTotals $totals,
    ): void {
        $this->dailyBoard = $dailyBoard;
        $this->workDay = $workDay;
        $this->intervalEditor = $intervalEditor;
        $this->formatter = $formatter;
        $this->rounds = $rounds;
        $this->totals = $totals;
    }

    public function mount(WorkClock $clock): void
    {
        $this->selectedDate = $clock->today()->toDateString();
    }

    public function previousDay(): void
    {
        $this->selectedDate = CarbonImmutable::parse($this->selectedDate)->subDay()->toDateString();
        $this->closeIntervalPanel();
    }

    public function nextDay(): void
    {
        $this->selectedDate = CarbonImmutable::parse($this->selectedDate)->addDay()->toDateString();
        $this->closeIntervalPanel();
    }

    public function goToday(WorkClock $clock): void
    {
        $this->selectedDate = $clock->today()->toDateString();
        $this->closeIntervalPanel();
    }

    public function openStartPanel(WorkDayService $workDay): void
    {
        $this->showStartPanel = true;
        $this->memo = '';
        $this->newTaskName = '';
        $this->selectedTaskId = '';
        $this->closeIntervalPanel();

        $suggested = $this->suggestedProjectId($workDay);
        $this->selectedProjectId = $suggested ?? '';
    }

    public function closeStartPanel(): void
    {
        $this->showStartPanel = false;
    }

    public function updatedSelectedProjectId(): void
    {
        $this->selectedTaskId = '';
    }

    public function updatedEditProjectId(): void
    {
        $this->editTaskId = '';
    }

    public function startSelected(WorkDayService $workDay): void
    {
        $task = Task::query()->with('project')->find($this->selectedTaskId);

        if ($task === null || $task->project === null || $task->project->unused || ! $task->status->isChoosable()) {
            $this->addError('selectedTaskId', '開始するタスクを選んでください。');

            return;
        }

        $entry = $workDay->startTask($task, $this->memo);
        $this->selectedDate = $entry->work_date->toDateString();
        $this->showStartPanel = false;
        unset($this->board);
    }

    public function startActivity(string $activityId, WorkDayService $workDay): void
    {
        $project = Project::query()->find($this->selectedProjectId);
        $activity = Activity::query()->find($activityId);

        if ($project === null || $project->unused || $activity === null || $activity->unused) {
            $this->addError('selectedProjectId', '案件と共通項目を選んでください。');

            return;
        }

        $entry = $workDay->startActivity($project, $activity, $this->memo);
        $this->selectedDate = $entry->work_date->toDateString();
        $this->showStartPanel = false;
        unset($this->board);
    }

    public function addTaskAndSelect(): void
    {
        $this->validate([
            'selectedProjectId' => ['required', 'exists:projects,id'],
            'newTaskName' => ['required', 'string', 'max:255'],
        ], [
            'selectedProjectId.required' => '案件を選んでください。',
            'newTaskName.required' => 'タスク名を入力してください。',
        ]);

        $project = Project::query()->findOrFail($this->selectedProjectId);
        $nextOrder = (int) Task::query()->where('project_id', $project->id)->max('display_order') + 1;

        $task = Task::query()->create([
            'project_id' => $project->id,
            'name' => trim($this->newTaskName),
            'planned_minutes' => null,
            'display_order' => $nextOrder,
            'status' => TaskStatus::NotStarted,
        ]);

        $this->selectedTaskId = $task->id;
        $this->newTaskName = '';
        unset($this->choosableTasks);
    }

    public function startBreak(WorkDayService $workDay): void
    {
        $entry = $workDay->startBreak();
        $this->selectedDate = $entry->work_date->toDateString();
        unset($this->board);
    }

    public function endWork(WorkDayService $workDay, WorkClock $clock): void
    {
        $openWorkDate = $workDay->openWorkDate();
        $workDay->endWorkDay();

        if ($openWorkDate !== null) {
            $this->selectedDate = $openWorkDate->toDateString();
        } else {
            $this->selectedDate = $clock->today()->toDateString();
        }

        unset($this->board);
    }

    public function refreshClock(): void
    {
        unset($this->board);
    }

    public function openAddPanel(): void
    {
        $this->resetIntervalForm();
        $this->showStartPanel = false;
        $this->showIntervalPanel = true;
        $this->intervalMode = 'add';
        $this->canEditStart = true;
        $this->contentKind = 'task';
        $this->editProjectId = $this->suggestedProjectId($this->workDay) ?? '';
        $this->startTime = '09:00';
        $this->endTime = '10:00';
    }

    public function openEntryEditor(string $entryId): void
    {
        $entry = TimeEntry::query()->with(['task', 'activity'])->findOrFail($entryId);
        $workDate = CarbonImmutable::parse($this->selectedDate)->startOfDay();

        $this->resetIntervalForm();
        $this->showStartPanel = false;
        $this->showIntervalPanel = true;
        $this->intervalMode = 'edit';
        $this->editingEntryId = $entry->id;
        $this->canEditStart = $this->intervalEditor->isFirstOfDay($entry);
        $this->startTime = $this->formatter->clockValue($entry->started_at);
        $this->startNextDay = $entry->started_at->toDateString() > $workDate->toDateString();
        $this->canKeepRunning = $entry->ended_at === null;
        $this->keepRunning = $entry->ended_at === null;
        $this->endTime = $entry->ended_at === null ? '' : $this->formatter->clockValue($entry->ended_at);
        $this->endNextDay = $entry->ended_at !== null && $entry->ended_at->toDateString() > $workDate->toDateString();
        $this->editMemo = $entry->memo;
        $this->fillContentFromEntry($entry);
    }

    public function openGapEditor(string $gapStart, string $gapEnd): void
    {
        $workDate = CarbonImmutable::parse($this->selectedDate)->startOfDay();
        $start = CarbonImmutable::parse($gapStart);
        $end = CarbonImmutable::parse($gapEnd);

        $this->resetIntervalForm();
        $this->showStartPanel = false;
        $this->showIntervalPanel = true;
        $this->intervalMode = 'gap';
        $this->gapStart = $start->toDateTimeString();
        $this->gapEnd = $end->toDateTimeString();
        $this->canEditStart = false;
        $this->startTime = $this->formatter->clockValue($start);
        $this->startNextDay = $start->toDateString() > $workDate->toDateString();
        $this->endTime = $this->formatter->clockValue($end);
        $this->endNextDay = $end->toDateString() > $workDate->toDateString();
        $this->contentKind = 'gap';
        $this->editProjectId = $this->suggestedProjectId($this->workDay) ?? '';
    }

    public function closeIntervalPanel(): void
    {
        $this->showIntervalPanel = false;
        $this->resetIntervalForm();
    }

    public function saveInterval(): void
    {
        $this->intervalError = '';
        $workDate = CarbonImmutable::parse($this->selectedDate)->startOfDay();
        $work = $this->workPayload();

        if ($this->intervalMode === 'add') {
            $startedAt = $this->formatter->at($workDate, $this->startTime, false);
            $endedAt = $this->formatter->at($workDate, $this->endTime, $this->endNextDay);

            if ($startedAt === null || $endedAt === null) {
                $this->intervalError = '時刻は 09:15 のように入力してください。';

                return;
            }

            $error = $this->intervalEditor->add($workDate, $startedAt, $endedAt, $work);
        } elseif ($this->intervalMode === 'gap') {
            $endedAt = $this->formatter->at($workDate, $this->endTime, $this->endNextDay);

            if ($endedAt === null) {
                $this->intervalError = '終了時刻を入力してください。';

                return;
            }

            $error = $this->intervalEditor->editGap(
                $workDate,
                CarbonImmutable::parse($this->gapStart),
                CarbonImmutable::parse($this->gapEnd),
                $endedAt,
                $this->contentKind === 'gap',
                $work,
            );
        } else {
            $entry = TimeEntry::query()->findOrFail($this->editingEntryId);
            $startedAt = $this->canEditStart
                ? $this->formatter->at($workDate, $this->startTime, $this->startNextDay)
                : null;
            $endedAt = $this->keepRunning ? null : $this->formatter->at($workDate, $this->endTime, $this->endNextDay);

            if ($this->canEditStart && $startedAt === null) {
                $this->intervalError = '時刻は 09:15 のように入力してください。';

                return;
            }

            if (! $this->keepRunning && $endedAt === null) {
                $this->intervalError = '終了時刻を入力してください。';

                return;
            }

            $error = $this->intervalEditor->update(
                $entry,
                $startedAt,
                $endedAt,
                $this->contentKind === 'gap',
                $work,
            );
        }

        if ($error !== null) {
            $this->intervalError = $error;

            return;
        }

        $this->closeIntervalPanel();
        unset($this->board);
    }

    public function saveRound(string $projectId): void
    {
        $project = Project::query()->find($projectId);
        $row = collect($this->board['project_times'])->firstWhere('id', $projectId);

        if ($project === null || ! is_array($row)) {
            return;
        }

        $error = $this->rounds->save(
            CarbonImmutable::parse($this->selectedDate)->startOfDay(),
            $project,
            $this->roundTexts[$projectId] ?? '',
            $row['actual_minutes'],
        );
        $this->roundError = $error ?? '';
        unset($this->board);

        if ($error === null) {
            unset($this->roundTexts[$projectId]);
        }
    }

    public function showTaskDetail(string $entryId): void
    {
        $this->detailEntryId = $this->detailEntryId === $entryId ? '' : $entryId;
    }

    public function deleteInterval(): void
    {
        if ($this->editingEntryId === '') {
            return;
        }

        $entry = TimeEntry::query()->findOrFail($this->editingEntryId);
        $this->intervalEditor->delete($entry);
        $this->closeIntervalPanel();
        unset($this->board);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function board(): array
    {
        return $this->dailyBoard->forDate(CarbonImmutable::parse($this->selectedDate)->startOfDay());
    }

    /**
     * @return list<Project>
     */
    #[Computed]
    public function choosableProjects(): array
    {
        return Project::query()
            ->where('unused', false)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * @return list<Task>
     */
    #[Computed]
    public function choosableTasks(): array
    {
        if ($this->selectedProjectId === '') {
            return [];
        }

        $runningTaskId = $this->workDay->openEntry()?->task_id;

        return Task::query()
            ->where('project_id', $this->selectedProjectId)
            ->whereIn('status', [TaskStatus::InProgress->value, TaskStatus::NotStarted->value])
            ->when($runningTaskId !== null, fn ($query) => $query->where('id', '!=', $runningTaskId))
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * @return list<Activity>
     */
    #[Computed]
    public function choosableActivities(): array
    {
        return Activity::query()
            ->where('unused', false)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * @return list<Project>
     */
    #[Computed]
    public function editProjects(): array
    {
        return Project::query()
            ->where(function ($query): void {
                $query->where('unused', false);
                if ($this->editProjectId !== '') {
                    $query->orWhere('id', $this->editProjectId);
                }
            })
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * @return list<Task>
     */
    #[Computed]
    public function editTasks(): array
    {
        if ($this->editProjectId === '') {
            return [];
        }

        $keepTaskId = $this->editTaskId;

        return Task::query()
            ->where('project_id', $this->editProjectId)
            ->where(function ($query) use ($keepTaskId): void {
                $query->whereIn('status', [TaskStatus::InProgress->value, TaskStatus::NotStarted->value]);
                if ($keepTaskId !== '') {
                    $query->orWhere('id', $keepTaskId);
                }
            })
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * @return list<Activity>
     */
    #[Computed]
    public function editActivities(): array
    {
        return Activity::query()
            ->where(function ($query): void {
                $query->where('unused', false);
                if ($this->editActivityId !== '') {
                    $query->orWhere('id', $this->editActivityId);
                }
            })
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function taskDetail(): ?array
    {
        if ($this->detailEntryId === '') {
            return null;
        }

        $entry = TimeEntry::query()->with('task.project')->find($this->detailEntryId);

        if ($entry?->task === null || $entry->is_break || $entry->activity_name !== '') {
            return null;
        }

        return $this->totals->taskDetail($entry->task);
    }

    public function render(): View
    {
        $this->syncRoundTexts($this->board);

        return view('livewire.daily-tracker');
    }

    /**
     * @param  array<string, mixed>  $board
     */
    private function syncRoundTexts(array $board): void
    {
        if ($this->roundDate !== $board['date']) {
            $this->roundDate = $board['date'];
            $this->roundTexts = [];
            $this->roundError = '';
            $this->detailEntryId = '';
        }

        $ids = [];

        foreach ($board['project_times'] as $row) {
            $id = (string) $row['id'];
            $ids[] = $id;
            if (! array_key_exists($id, $this->roundTexts)) {
                $this->roundTexts[$id] = $row['rounded'];
            }
        }

        foreach (array_keys($this->roundTexts) as $id) {
            if (! in_array((string) $id, $ids, true)) {
                unset($this->roundTexts[$id]);
            }
        }
    }

    private function suggestedProjectId(WorkDayService $workDay): ?string
    {
        $open = $workDay->openEntry();

        if ($open?->project_id !== null) {
            return $open->project_id;
        }

        if ($open?->task?->project_id !== null) {
            return $open->task->project_id;
        }

        return Project::query()
            ->where('unused', false)
            ->orderBy('display_order')
            ->orderBy('id')
            ->value('id');
    }

    private function resetIntervalForm(): void
    {
        $this->intervalMode = '';
        $this->editingEntryId = '';
        $this->gapStart = '';
        $this->gapEnd = '';
        $this->startTime = '';
        $this->startNextDay = false;
        $this->canEditStart = false;
        $this->endTime = '';
        $this->endNextDay = false;
        $this->keepRunning = false;
        $this->canKeepRunning = false;
        $this->contentKind = 'task';
        $this->editProjectId = '';
        $this->editTaskId = '';
        $this->editActivityId = '';
        $this->editMemo = '';
        $this->intervalError = '';
    }

    private function fillContentFromEntry(TimeEntry $entry): void
    {
        if ($entry->is_break) {
            $this->contentKind = 'break';

            return;
        }

        if ($entry->activity_id !== null || $entry->activity_name !== '') {
            $this->contentKind = 'activity';
            $this->editProjectId = (string) $entry->project_id;
            $this->editActivityId = (string) $entry->activity_id;

            return;
        }

        $this->contentKind = 'task';
        $this->editTaskId = (string) $entry->task_id;
        $this->editProjectId = (string) ($entry->task?->project_id ?? $entry->project_id);
    }

    /**
     * @return array{is_break: bool, task_id: ?string, project_id: ?string, activity_id: ?string, memo: string}
     */
    private function workPayload(): array
    {
        return [
            'is_break' => $this->contentKind === 'break',
            'task_id' => $this->contentKind === 'task' && $this->editTaskId !== '' ? $this->editTaskId : null,
            'project_id' => $this->editProjectId !== '' ? $this->editProjectId : null,
            'activity_id' => $this->contentKind === 'activity' && $this->editActivityId !== '' ? $this->editActivityId : null,
            'memo' => $this->editMemo,
        ];
    }
}
